<?php

declare(strict_types=1);

namespace App\Services\Facturacion;

use App\Contracts\EmisorComprobante;
use App\DTOs\Facturacion\EmitirComprobanteDTO;
use App\DTOs\Facturacion\ResultadoEnvio;
use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Models\Tenant;
use App\Services\Facturacion\Pse\FacturaloEmisionService;
use App\Services\Tenant\TenantPlanService;
use App\Traits\SunatTrait;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Registra boletas y facturas y las envía por el método de la empresa.
 *
 * Correlativo y bolsa de comprobantes:
 * - Se reservan en la misma transacción que crea el comprobante, y solo si la configuración está completa.
 * - Aceptado: quedan consumidos.
 * - Rechazado (SUNAT o PSE): el número no se reutiliza; el cupo de la bolsa se devuelve.
 * - Sin respuesta definitiva: queda `pendiente` con el mismo número y cupo; se reintenta.
 */
class FacturacionService
{
    use SunatTrait;

    /** Un envío que no terminó en este tiempo se considera abandonado y se puede repetir. */
    private const MINUTOS_ENVIO_ABANDONADO = 2;

    private const SIN_NUMERO = '00000000';

    public function __construct(
        private readonly SunatService $sunat,
        private readonly FacturaloEmisionService $pse,
        private readonly TenantPlanService $plan,
    ) {}

    /** Punto único que decide quién emite. */
    public function emisorPara(string $metodo): EmisorComprobante
    {
        return $metodo === ConfiguracionEmpresa::METODO_PSE ? $this->pse : $this->sunat;
    }

    /**
     * Lo que impide emitir hoy desde la sucursal; vacío si todo está listo.
     *
     * @return array<int, string>
     */
    public function impedimentos(Sucursal $sucursal): array
    {
        $configuracion = $sucursal->empresa?->configuracion;

        if (! $configuracion) {
            return ['La empresa no tiene configuración de facturación electrónica.'];
        }

        if (! $configuracion->fe_activo) {
            return ['La facturación electrónica está desactivada para esta empresa.'];
        }

        $faltantes = $this->emisorPara($configuracion->metodo_emision ?? ConfiguracionEmpresa::METODO_CERTIFICADO)
            ->faltantes($configuracion, $sucursal, $configuracion->tipo_envio);

        if (! preg_match('/^\d{11}$/', (string) $sucursal->empresa->ruc)) {
            $faltantes[] = 'El RUC de la empresa debe tener 11 dígitos.';
        }

        return $faltantes;
    }

    /**
     * @param  string  $metodo  El que atiende el controlador; debe ser el configurado en la empresa.
     *
     * @throws ValidationException
     */
    public function emitir(EmitirComprobanteDTO $dto, int $sucursalId, int $userId, string $metodo): Comprobante
    {
        // Un doble clic o un reintento del navegador devuelven el comprobante ya creado.
        if ($existente = $this->porClave($dto->clave_emision, $sucursalId)) {
            return $existente;
        }

        $sucursal = Sucursal::query()->with('empresa.configuracion')->findOrFail($sucursalId);
        $configuracion = $sucursal->empresa?->configuracion;

        if (($configuracion->metodo_emision ?? ConfiguracionEmpresa::METODO_CERTIFICADO) !== $metodo) {
            $this->fallar('emision', 'La empresa no emite con este método.');
        }

        if ($impedimentos = $this->impedimentos($sucursal)) {
            $this->fallar('emision', implode(' ', $impedimentos));
        }

        /** @var ConfiguracionEmpresa $configuracion */
        $serie = $this->serieDe($dto, $sucursalId);
        $datos = $this->prepararDatos($dto, (float) $configuracion->igv);

        try {
            $comprobante = DB::transaction(fn (): Comprobante => $this->registrar($dto, $datos, $serie, $sucursal, $configuracion, $userId));
        } catch (UniqueConstraintViolationException) {
            // La transacción se revirtió: ni correlativo ni cupo quedaron consumidos.
            return $this->porClave($dto->clave_emision, $sucursalId)
                ?? $this->fallar('serie_id', "Ya existe un comprobante con el siguiente número de la serie {$serie->codigo_serie}: ajusta su número actual.");
        }

        return $this->despachar($comprobante, $configuracion);
    }

    /**
     * Vuelve a enviar un comprobante pendiente, con el mismo número.
     *
     * @throws ValidationException
     */
    public function reintentar(Comprobante $comprobante, string $metodo): Comprobante
    {
        if ($comprobante->estado !== Comprobante::ESTADO_PENDIENTE) {
            $this->fallar('emision', 'Este comprobante ya tiene una respuesta definitiva.');
        }

        if ($comprobante->metodo_emision !== $metodo) {
            $this->fallar('emision', 'El comprobante se generó con el otro método de emisión.');
        }

        $sucursal = $comprobante->sucursal;
        $configuracion = $sucursal->empresa?->configuracion;

        if (! $configuracion) {
            $this->fallar('emision', 'La empresa no tiene configuración de facturación electrónica.');
        }

        $faltantes = $this->emisorPara($metodo)->faltantes($configuracion, $sucursal, $comprobante->entorno);

        if ($faltantes !== []) {
            $this->fallar('emision', implode(' ', $faltantes));
        }

        return $this->despachar($comprobante, $configuracion);
    }

    /** Aplica una respuesta de SUNAT o del PSE. Solo cambia comprobantes que siguen pendientes. */
    public function aplicarResultado(Comprobante $comprobante, ResultadoEnvio $resultado): Comprobante
    {
        $carpeta = "comprobantes/{$comprobante->empresa_id}/{$comprobante->entorno}";
        $archivos = [];

        if ($resultado->xml !== null) {
            $archivos['xml_path'] = "{$carpeta}/{$comprobante->nombre_archivo}.xml";
            Storage::disk('local')->put($archivos['xml_path'], $resultado->xml);
        }

        if ($resultado->cdrZip !== null) {
            $archivos['cdr_path'] = "{$carpeta}/R-{$comprobante->nombre_archivo}.zip";
            Storage::disk('local')->put($archivos['cdr_path'], $resultado->cdrZip);
        }

        return DB::transaction(function () use ($comprobante, $resultado, $archivos): Comprobante {
            $actual = Comprobante::query()->lockForUpdate()->findOrFail($comprobante->id);

            if ($actual->estado !== Comprobante::ESTADO_PENDIENTE) {
                return $actual;
            }

            $definitivo = $resultado->estado !== Comprobante::ESTADO_PENDIENTE;

            $actual->update($archivos + [
                'estado' => $resultado->estado,
                'sunat_codigo' => $resultado->codigo !== null ? mb_substr($resultado->codigo, 0, 20) : null,
                'sunat_mensaje' => $resultado->mensaje,
                'sunat_notas' => $resultado->notas ?: null,
                'hash' => $resultado->hash ?? $actual->hash,
                'facturalo_documento_id' => $resultado->facturaloDocumentoId ?? $actual->facturalo_documento_id,
                'enviando_desde' => null,
                'respondido_at' => $definitivo ? now() : null,
            ]);

            $tenant = tenant();

            // Solo boletas y facturas gastan bolsa.
            if ($resultado->estado === Comprobante::ESTADO_RECHAZADO && $tenant instanceof Tenant && ! $actual->esNota()) {
                $this->plan->devolverComprobante($tenant);
            }

            return $actual;
        });
    }

    /**
     * Envíos sin respuesta definitiva: boletas y facturas, o solo notas.
     *
     * @return Collection<int, Comprobante>
     */
    public function pendientes(int $sucursalId, bool $notas = false): Collection
    {
        $tipos = $notas
            ? [Comprobante::TIPO_NOTA_CREDITO, Comprobante::TIPO_NOTA_DEBITO]
            : [Comprobante::TIPO_FACTURA, Comprobante::TIPO_BOLETA];

        return Comprobante::query()
            ->where('sucursal_id', $sucursalId)
            ->whereIn('tipo_documento', $tipos)
            ->pendientes()
            ->latest('id')
            ->limit(20)
            ->get();
    }

    /** Envía un documento pendiente ya registrado y aplica la respuesta. */
    public function despachar(Comprobante $comprobante, ConfiguracionEmpresa $configuracion): Comprobante
    {
        // Reserva el envío para que dos peticiones no manden el mismo comprobante a la vez.
        $reservado = Comprobante::query()
            ->whereKey($comprobante->id)
            ->pendientes()
            ->where(fn ($q) => $q
                ->whereNull('enviando_desde')
                ->orWhere('enviando_desde', '<', now()->subMinutes(self::MINUTOS_ENVIO_ABANDONADO)))
            ->update(['enviando_desde' => now()]);

        if ($reservado === 0) {
            return $comprobante->refresh();
        }

        try {
            $resultado = $this->emisorPara($comprobante->metodo_emision)->enviar($comprobante, $configuracion);
        } catch (Throwable $e) {
            Log::error('Error al enviar un comprobante electrónico', [
                'comprobante_id' => $comprobante->id,
                'error' => $e->getMessage(),
            ]);

            // Solo los mensajes propios (p. ej. del certificado): otros errores pueden traer detalles internos.
            $resultado = ResultadoEnvio::pendiente(null, $e::class === RuntimeException::class ? $e->getMessage() : 'No se pudo completar el envío.');
        }

        return $this->aplicarResultado($comprobante, $resultado);
    }

    private function porClave(string $clave, int $sucursalId): ?Comprobante
    {
        return Comprobante::query()->where('sucursal_id', $sucursalId)->where('clave_emision', $clave)->first();
    }

    private function serieDe(EmitirComprobanteDTO $dto, int $sucursalId): Serie
    {
        $esFactura = $dto->tipo_documento === Comprobante::TIPO_FACTURA;

        $serie = Serie::query()
            ->where('sucursal_id', $sucursalId)
            ->where('tipo_documento', $esFactura ? Serie::TIPO_FACTURA : Serie::TIPO_BOLETA)
            ->where('estado', 'activo')
            ->findOrFail($dto->serie_id);

        $letra = $esFactura ? 'F' : 'B';

        if (! preg_match("/^{$letra}[A-Z0-9]{3}$/", $serie->codigo_serie)) {
            $this->fallar('serie_id', "La serie {$serie->codigo_serie} no es válida: debe tener 4 caracteres y empezar con {$letra}.");
        }

        return $serie;
    }

    /**
     * Calcula los importes y valida las reglas que dependen de ellos.
     *
     * @return array<string, mixed>
     */
    private function prepararDatos(EmitirComprobanteDTO $dto, float $porcentajeIgv): array
    {
        $items = array_map(static fn (array $item): array => array_merge($item, [
            'tipo_afectacion_igv' => $item['gratuito']
                ? self::AFECTACION_GRATUITA[$item['tipo_afectacion_igv']]
                : $item['tipo_afectacion_igv'],
        ]), $dto->items);

        $icbper = (float) config('facturacion.icbper');
        $tipoCambio = $dto->tipo_cambio ?? 1.0;

        if ($dto->descuento_global > 0) {
            $gravadoCobrado = array_sum(array_map(
                static fn (array $i): float => $i['tipo_afectacion_igv'] === '10' ? round($i['cantidad'] * $i['precio_unitario'] - $i['descuento'], 2) : 0.0,
                $items,
            ));

            if ($dto->descuento_global >= round($gravadoCobrado, 2)) {
                $this->fallar('descuento_global', 'El descuento global solo reduce las ventas gravadas y debe ser menor que su importe.');
            }
        }

        $totales = $this->calcularTotalesSunat($items, $dto->descuento_global, $porcentajeIgv, round($icbper / $tipoCambio, 2));
        $total = $totales['mto_imp_venta'];
        $todoGratuito = ! array_filter($totales['detalles'], static fn (array $d): bool => ! $d['gratuito']);

        if ($total <= 0 && ! $todoGratuito) {
            $this->fallar('items', 'El total del comprobante debe ser mayor que cero.');
        }

        $cliente = $this->normalizarCliente($dto);
        $identificado = $cliente['numero_documento'] !== self::SIN_NUMERO;
        $maximoSinDocumento = (float) config('facturacion.boleta_maximo_sin_documento');

        if (! $identificado && round($total * $tipoCambio, 2) > $maximoSinDocumento) {
            $this->fallar('cliente.numero_documento', "Sobre S/ {$maximoSinDocumento} la boleta debe identificar al cliente.");
        }

        $detraccion = null;
        $detraccionEnMoneda = 0.0;

        if ($dto->detraccion) {
            if ($total <= 0) {
                $this->fallar('detraccion.codigo', 'Una operación gratuita no está sujeta a detracción.');
            }

            if (! $identificado) {
                $this->fallar('cliente.numero_documento', 'Con detracción se debe identificar al cliente.');
            }

            // El depósito siempre se informa en soles.
            $monto = round($total * $tipoCambio * $dto->detraccion['porcentaje'] / 100, 2);
            $detraccion = $dto->detraccion + ['monto' => $monto];
            $detraccionEnMoneda = round($monto / $tipoCambio, 2);
        }

        $neto = round($total - $detraccionEnMoneda, 2);
        $esCredito = $dto->forma_pago === Comprobante::FORMA_CREDITO;

        if ($esCredito) {
            if ($total <= 0) {
                $this->fallar('forma_pago', 'Una operación gratuita no se vende al crédito.');
            }

            if (! $identificado) {
                $this->fallar('cliente.numero_documento', 'Al crédito se debe identificar al cliente.');
            }

            $suma = round(array_sum(array_column($dto->cuotas, 'monto')), 2);

            if (abs($suma - $neto) >= 0.01) {
                $this->fallar('cuotas', sprintf(
                    'Las cuotas suman %.2f y deben sumar %.2f%s.',
                    $suma,
                    $neto,
                    $detraccion ? ' (total menos la detracción)' : '',
                ));
            }
        }

        $fechaEmision = CarbonImmutable::createFromFormat('Y-m-d', $dto->fecha_emision)->setTimeFrom(now());

        return [
            'tipo_doc' => $dto->tipo_documento,
            'fecha_emision' => $fechaEmision->format('Y-m-d H:i:s'),
            'moneda' => $dto->moneda,
            'tipo_cambio' => $dto->tipo_cambio,
            'tipo_operacion' => $detraccion ? '1001' : '0101',
            'forma_pago' => $dto->forma_pago,
            'cuotas' => $dto->cuotas,
            'fecha_vencimiento' => $esCredito ? collect($dto->cuotas)->max('fecha') : null,
            'monto_neto_pendiente' => $esCredito ? $neto : null,
            'porcentaje_igv' => $porcentajeIgv,
            'cliente' => $cliente,
            'detraccion' => $detraccion,
            'observaciones' => $dto->observaciones,
            'orden_compra' => $dto->orden_compra,
            'leyendas' => $this->generarLeyendas($total, $dto->moneda, $todoGratuito, $detraccion !== null),
        ] + $totales;
    }

    /** @return array{tipo_documento: string, numero_documento: string, nombre: string, direccion: string|null} */
    private function normalizarCliente(EmitirComprobanteDTO $dto): array
    {
        $cliente = $dto->cliente;
        $sinDocumento = $cliente['tipo_documento'] === Cliente::DOC_SIN_DOCUMENTO;

        return [
            'tipo_documento' => $cliente['tipo_documento'],
            'numero_documento' => $sinDocumento ? self::SIN_NUMERO : mb_strtoupper((string) $cliente['numero_documento']),
            'nombre' => trim((string) $cliente['nombre']) ?: 'CLIENTES VARIOS',
            'direccion' => $cliente['direccion'],
        ];
    }

    /** @param array<string, mixed> $datos */
    private function registrar(
        EmitirComprobanteDTO $dto,
        array $datos,
        Serie $serie,
        Sucursal $sucursal,
        ConfiguracionEmpresa $configuracion,
        int $userId,
    ): Comprobante {
        $correlativo = Serie::query()->lockForUpdate()->findOrFail($serie->id)->incrementNumber();
        $datos = ['serie' => $serie->codigo_serie, 'correlativo' => $correlativo] + $datos;

        return $this->crearRegistro($datos, [
            'empresa_id' => $sucursal->empresa_id,
            'sucursal_id' => $sucursal->id,
            'serie_id' => $serie->id,
            'user_id' => $userId,
            'cliente_id' => $this->clienteDelCatalogo($datos['cliente'])?->id,
            'metodo_pago_id' => $dto->metodo_pago_id,
            'referencia_pago' => $dto->referencia_pago,
            'clave_emision' => $dto->clave_emision,
            'metodo_emision' => $configuracion->metodo_emision,
            'entorno' => $configuracion->tipo_envio,
            'nombre_archivo' => implode('-', [$sucursal->empresa->ruc, $datos['tipo_doc'], $serie->codigo_serie, $correlativo]),
        ]);
    }

    /**
     * Guarda un comprobante o nota ya calculado, pendiente de envío.
     *
     * @param  array<string, mixed>  $datos  Con serie y correlativo.
     * @param  array<string, mixed>  $atributos  Contexto y referencias propias del documento.
     */
    public function crearRegistro(array $datos, array $atributos): Comprobante
    {
        $cliente = $datos['cliente'];

        $comprobante = Comprobante::create($atributos + [
            'tipo_documento' => $datos['tipo_doc'],
            'serie' => $datos['serie'],
            'correlativo' => $datos['correlativo'],
            'fecha_emision' => $datos['fecha_emision'],
            'fecha_vencimiento' => $datos['fecha_vencimiento'],
            'tipo_operacion' => $datos['tipo_operacion'],
            'moneda' => $datos['moneda'],
            'tipo_cambio' => $datos['tipo_cambio'],
            'forma_pago' => $datos['forma_pago'],
            'cliente_tipo_documento' => $cliente['tipo_documento'],
            'cliente_numero_documento' => $cliente['numero_documento'],
            'cliente_nombre' => $cliente['nombre'],
            'cliente_direccion' => $cliente['direccion'],
            'mto_oper_gravadas' => $datos['mto_oper_gravadas'],
            'mto_oper_exoneradas' => $datos['mto_oper_exoneradas'],
            'mto_oper_inafectas' => $datos['mto_oper_inafectas'],
            'mto_oper_gratuitas' => $datos['mto_oper_gratuitas'],
            'mto_igv' => $datos['mto_igv'],
            'mto_igv_gratuitas' => $datos['mto_igv_gratuitas'],
            'mto_icbper' => $datos['icbper'],
            'mto_descuento_global' => $datos['mto_descuento_global'],
            'valor_venta' => $datos['valor_venta'],
            'total_impuestos' => $datos['total_impuestos'],
            'mto_imp_venta' => $datos['mto_imp_venta'],
            'detraccion_codigo' => $datos['detraccion']['codigo'] ?? null,
            'detraccion_monto' => $datos['detraccion']['monto'] ?? 0,
            'datos_emision' => $datos,
            'estado' => Comprobante::ESTADO_PENDIENTE,
        ]);

        $comprobante->detalles()->createMany(array_map(static fn (array $d): array => [
            'producto_id' => $d['producto_id'],
            'codigo' => $d['codigo'],
            'descripcion' => $d['descripcion'],
            'unidad_medida' => $d['unidad_medida'],
            'cantidad' => $d['cantidad'],
            'precio_unitario' => $d['precio_unitario'],
            'descuento' => $d['descuento'],
            'tipo_afectacion_igv' => $d['tipo_afectacion_igv'],
            'impuesto_bolsa' => $d['impuesto_bolsa'],
            'mto_valor_venta' => $d['mto_valor_venta'],
            'mto_igv' => $d['igv'],
            'mto_icbper' => $d['icbper'],
            'total' => $d['total'],
        ], $datos['detalles']));

        return $comprobante;
    }

    /**
     * El cliente identificado queda en el catálogo; si ya existe no se modifica.
     *
     * @param  array{tipo_documento: string, numero_documento: string, nombre: string, direccion: string|null}  $cliente
     */
    private function clienteDelCatalogo(array $cliente): ?Cliente
    {
        if ($cliente['numero_documento'] === self::SIN_NUMERO) {
            return null;
        }

        return Cliente::query()->firstOrCreate(
            ['tipo_documento' => $cliente['tipo_documento'], 'numero_documento' => $cliente['numero_documento']],
            ['nombre' => mb_substr($cliente['nombre'], 0, 200), 'direccion' => $cliente['direccion']],
        );
    }

    /** @throws ValidationException */
    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
