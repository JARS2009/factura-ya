<?php

declare(strict_types=1);

namespace App\Services\Facturacion;

use App\DTOs\Facturacion\EmitirNotaDTO;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Traits\SunatTrait;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Notas de crédito y débito sobre boletas y facturas emitidas aquí. Se envían, reintentan y
 * anulan como cualquier comprobante; no descuentan de la bolsa.
 */
class NotaService
{
    use SunatTrait;

    /** Motivos que devuelven el comprobante entero: sus líneas no se editan. */
    public const MOTIVOS_TOTALES = ['01', '02', '06'];

    /** Cambia montos o fechas de las cuotas: la nota va en cero. */
    public const MOTIVO_CUOTAS = '13';

    /** SUNAT los acepta en boletas solo con la observación 4367: no se ofrecen. */
    private const SOLO_FACTURA = ['04', '05', '08', self::MOTIVO_CUOTAS];

    public function __construct(private readonly FacturacionService $facturacion) {}

    /**
     * Motivos disponibles para un tipo de nota sobre un comprobante.
     *
     * @return array<string, string>
     */
    public function motivos(string $tipoNota, Comprobante $afectado): array
    {
        $motivos = (array) config('facturacion.notas')[$tipoNota];
        $disponibles = [];

        foreach ($motivos as $codigo => $nombre) {
            $codigo = str_pad((string) $codigo, 2, '0', STR_PAD_LEFT);

            if ($tipoNota === Comprobante::TIPO_NOTA_CREDITO && ! $afectado->esFactura() && in_array($codigo, self::SOLO_FACTURA, true)) {
                continue;
            }

            if ($tipoNota === Comprobante::TIPO_NOTA_CREDITO && $codigo === self::MOTIVO_CUOTAS && $afectado->forma_pago !== Comprobante::FORMA_CREDITO) {
                continue;
            }

            $disponibles[$codigo] = (string) $nombre;
        }

        return $disponibles;
    }

    /** Motivo por el que no admite notas, o null si las admite. */
    public function impedimento(Comprobante $afectado): ?string
    {
        if (! in_array($afectado->tipo_documento, [Comprobante::TIPO_FACTURA, Comprobante::TIPO_BOLETA], true)) {
            return 'Las notas modifican boletas o facturas.';
        }

        if ($afectado->estado !== Comprobante::ESTADO_ACEPTADO) {
            return 'El comprobante debe estar aceptado por SUNAT y no anulado.';
        }

        return $afectado->tieneBajaEnCurso() ? 'El comprobante tiene una baja en proceso.' : null;
    }

    /** Lo que todavía se puede acreditar: el total menos las notas de crédito vigentes. */
    public function disponible(Comprobante $afectado): float
    {
        $acreditado = (float) $afectado->notas()
            ->where('tipo_documento', Comprobante::TIPO_NOTA_CREDITO)
            ->whereIn('estado', [Comprobante::ESTADO_PENDIENTE, Comprobante::ESTADO_ACEPTADO])
            ->sum('mto_imp_venta');

        return round((float) $afectado->mto_imp_venta - $acreditado, 2);
    }

    /**
     * Líneas del comprobante tal como se cobraron, listas para la nota. El descuento global se
     * reparte entre las líneas gravadas para que el total cuadre con lo cobrado.
     *
     * @return array<int, array{producto_id: int|null, codigo: string|null, descripcion: string, unidad_medida: string, cantidad: float, precio_unitario: float, descuento: float, tipo_afectacion_igv: string, gratuito: bool, impuesto_bolsa: bool}>
     */
    public function lineasDeReferencia(Comprobante $afectado): array
    {
        $detalles = $afectado->datos_emision['detalles'] ?? [];
        $descuentoGlobal = (float) ($afectado->datos_emision['mto_descuento_global'] ?? 0);

        $brutos = [];

        foreach ($detalles as $indice => $d) {
            if ($d['tipo_afectacion_igv'] === '10') {
                $brutos[$indice] = round($d['cantidad'] * $d['precio_unitario'] - $d['descuento'], 2);
            }
        }

        $repartido = [];
        $acumulado = 0.0;
        $ultimo = array_key_last($brutos);

        foreach ($brutos as $indice => $bruto) {
            // La última línea absorbe los céntimos del reparto.
            $repartido[$indice] = $indice === $ultimo
                ? round($descuentoGlobal - $acumulado, 2)
                : round($descuentoGlobal * $bruto / array_sum($brutos), 2);
            $acumulado += $repartido[$indice];
        }

        $base = array_flip(self::AFECTACION_GRATUITA);

        $lineas = [];

        foreach ($detalles as $indice => $d) {
            $lineas[] = [
                'producto_id' => $d['producto_id'] ?? null,
                'codigo' => $d['codigo'] ?? null,
                'descripcion' => $d['descripcion'],
                'unidad_medida' => $d['unidad_medida'],
                'cantidad' => (float) $d['cantidad'],
                'precio_unitario' => (float) $d['precio_unitario'],
                'descuento' => round($d['descuento'] + ($repartido[$indice] ?? 0), 2),
                'tipo_afectacion_igv' => (string) ($base[$d['tipo_afectacion_igv']] ?? $d['tipo_afectacion_igv']),
                'gratuito' => isset($base[$d['tipo_afectacion_igv']]),
                'impuesto_bolsa' => (bool) $d['impuesto_bolsa'],
            ];
        }

        return $lineas;
    }

    /** @throws ValidationException */
    public function emitir(EmitirNotaDTO $dto, int $sucursalId, int $userId, string $metodo): Comprobante
    {
        if ($existente = $this->porClave($dto->clave_emision, $sucursalId)) {
            return $existente;
        }

        $sucursal = Sucursal::query()->with('empresa.configuracion')->findOrFail($sucursalId);
        $configuracion = $sucursal->empresa?->configuracion;

        if (($configuracion->metodo_emision ?? ConfiguracionEmpresa::METODO_CERTIFICADO) !== $metodo) {
            $this->fallar('emision', 'La empresa no emite con este método.');
        }

        if ($impedimentos = $this->facturacion->impedimentos($sucursal)) {
            $this->fallar('emision', implode(' ', $impedimentos));
        }

        /** @var ConfiguracionEmpresa $configuracion */
        $afectado = Comprobante::query()->where('sucursal_id', $sucursalId)->findOrFail($dto->comprobante_id);
        $this->validarReferencia($dto, $afectado, $configuracion);
        $serie = $this->serieDe($dto, $afectado, $sucursalId);

        try {
            $nota = DB::transaction(function () use ($dto, $afectado, $serie, $sucursal, $configuracion, $userId): Comprobante {
                // El bloqueo impide que dos notas simultáneas superen juntas el total.
                $afectado = Comprobante::query()->lockForUpdate()->findOrFail($afectado->id);

                return $this->registrar($dto, $this->prepararDatos($dto, $afectado), $afectado, $serie, $sucursal, $configuracion, $userId);
            });
        } catch (UniqueConstraintViolationException) {
            return $this->porClave($dto->clave_emision, $sucursalId)
                ?? $this->fallar('serie_id', "Ya existe una nota con el siguiente número de la serie {$serie->codigo_serie}: ajusta su número actual.");
        }

        return $this->facturacion->despachar($nota, $configuracion);
    }

    private function porClave(string $clave, int $sucursalId): ?Comprobante
    {
        return Comprobante::query()->where('sucursal_id', $sucursalId)->where('clave_emision', $clave)->first();
    }

    private function validarReferencia(EmitirNotaDTO $dto, Comprobante $afectado, ConfiguracionEmpresa $configuracion): void
    {
        if ($impedimento = $this->impedimento($afectado)) {
            $this->fallar('comprobante_id', $impedimento);
        }

        if ($afectado->entorno !== $configuracion->tipo_envio) {
            $this->fallar('comprobante_id', "El comprobante se emitió en {$afectado->entorno} y la empresa ahora emite en {$configuracion->tipo_envio}.");
        }

        if (! array_key_exists($dto->motivo_codigo, $this->motivos($dto->tipo_documento, $afectado))) {
            $this->fallar('motivo_codigo', 'Ese motivo no se aplica a este comprobante.');
        }

        if ($dto->fecha_emision < $afectado->fecha_emision->toDateString()) {
            $this->fallar('fecha_emision', 'La nota no puede ser anterior al comprobante que modifica.');
        }
    }

    private function serieDe(EmitirNotaDTO $dto, Comprobante $afectado, int $sucursalId): Serie
    {
        $serie = Serie::query()
            ->where('sucursal_id', $sucursalId)
            ->where('tipo_documento', $dto->tipo_documento === Comprobante::TIPO_NOTA_CREDITO ? Serie::TIPO_NOTA_CREDITO : Serie::TIPO_NOTA_DEBITO)
            ->where('estado', 'activo')
            ->findOrFail($dto->serie_id);

        // Las notas de factura usan series F…; las de boleta, series B….
        $letra = $afectado->serie[0];

        if (! preg_match("/^{$letra}[A-Z0-9]{3}$/", $serie->codigo_serie)) {
            $this->fallar('serie_id', "Para {$afectado->numero} la serie de la nota debe tener 4 caracteres y empezar con {$letra}.");
        }

        return $serie;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function prepararDatos(EmitirNotaDTO $dto, Comprobante $afectado): array
    {
        $original = $afectado->datos_emision;
        $esCredito = $dto->tipo_documento === Comprobante::TIPO_NOTA_CREDITO;
        $ajustaCuotas = $esCredito && $dto->motivo_codigo === self::MOTIVO_CUOTAS;

        $items = $esCredito && in_array($dto->motivo_codigo, [...self::MOTIVOS_TOTALES, self::MOTIVO_CUOTAS], true)
            ? $this->lineasDeReferencia($afectado)
            : $dto->items;

        if ($items === []) {
            $this->fallar('items', 'Agrega al menos un ítem.');
        }

        $items = array_map(static function (array $item): array {
            if ($item['gratuito']) {
                $item['tipo_afectacion_igv'] = self::AFECTACION_GRATUITA[$item['tipo_afectacion_igv']];
            }

            return $item;
        }, $items);

        $porcentajeIgv = (float) ($original['porcentaje_igv'] ?? 18);
        $tipoCambio = (float) ($original['tipo_cambio'] ?? 1) ?: 1.0;
        $totales = $this->calcularTotalesSunat($items, 0, $porcentajeIgv, round((float) config('facturacion.icbper') / $tipoCambio, 2), true);
        $cuotas = [];
        $referencia = [];

        if ($ajustaCuotas) {
            $cuotas = $this->validarCuotas($dto, $afectado);
            // Facturalo recibe los ítems con su precio y los deja en cero; Greenter los necesita ya en cero.
            $referencia = ['detalles_referencia' => $totales['detalles']];
            $totales = $this->enCero($totales);
        } else {
            $total = $totales['mto_imp_venta'];
            $todoGratuito = ! array_filter($totales['detalles'], static fn (array $d): bool => ! $d['gratuito']);

            if ($total <= 0 && ! $todoGratuito) {
                $this->fallar('items', 'El total de la nota debe ser mayor que cero.');
            }

            if ($esCredito && $total > $this->disponible($afectado) + 0.001) {
                $this->fallar('items', sprintf('La nota suma %.2f y de %s solo quedan %.2f por acreditar.', $total, $afectado->numero, $this->disponible($afectado)));
            }
        }

        $fechaEmision = CarbonImmutable::createFromFormat('Y-m-d', $dto->fecha_emision)->setTimeFrom(now());
        $todoGratuito = $totales['mto_imp_venta'] <= 0 && ! $ajustaCuotas;

        return [
            'tipo_doc' => $dto->tipo_documento,
            'fecha_emision' => $fechaEmision->format('Y-m-d H:i:s'),
            'moneda' => $afectado->moneda,
            'tipo_cambio' => $original['tipo_cambio'] ?? null,
            'tipo_operacion' => '0101',
            'forma_pago' => $ajustaCuotas ? Comprobante::FORMA_CREDITO : Comprobante::FORMA_CONTADO,
            'cuotas' => $cuotas,
            'fecha_vencimiento' => $cuotas ? collect($cuotas)->max('fecha') : null,
            'monto_neto_pendiente' => $cuotas ? round(array_sum(array_column($cuotas, 'monto')), 2) : null,
            'porcentaje_igv' => $porcentajeIgv,
            'cliente' => $original['cliente'],
            'detraccion' => null,
            'observaciones' => $dto->observaciones,
            'orden_compra' => null,
            'leyendas' => $this->generarLeyendas($totales['mto_imp_venta'], $afectado->moneda, $todoGratuito),
            'nota' => [
                'tipo_afectado' => $afectado->tipo_documento,
                'serie_afectado' => $afectado->serie,
                'correlativo_afectado' => $afectado->correlativo,
                'numero_afectado' => "{$afectado->serie}-{$afectado->correlativo}",
                'codigo_motivo' => $dto->motivo_codigo,
                'descripcion' => $dto->motivo_descripcion,
            ] + $referencia,
        ] + $totales;
    }

    /** @return array<int, array{monto: float, fecha: string}> */
    private function validarCuotas(EmitirNotaDTO $dto, Comprobante $afectado): array
    {
        if ($dto->cuotas === []) {
            $this->fallar('cuotas', 'Indica las nuevas cuotas.');
        }

        $suma = round(array_sum(array_column($dto->cuotas, 'monto')), 2);
        $maximo = (float) ($afectado->datos_emision['monto_neto_pendiente'] ?? $afectado->mto_imp_venta);

        if ($suma > $maximo + 0.001) {
            $this->fallar('cuotas', sprintf('Las cuotas suman %.2f y no pueden superar el saldo al crédito de %.2f.', $suma, $maximo));
        }

        return $dto->cuotas;
    }

    /**
     * SUNAT exige importe total cero en el motivo 13 (error 3315): queda una línea sin valor.
     *
     * @param  array<string, mixed>  $totales
     * @return array<string, mixed>
     */
    private function enCero(array $totales): array
    {
        $totales['detalles'] = [array_merge($totales['detalles'][0], [
            'cantidad' => 1.0, 'precio_unitario' => 0.0, 'descuento' => 0.0, 'tipo_afectacion_igv' => '10', 'gratuito' => false,
            'impuesto_bolsa' => false, 'factor_icbper' => null, 'icbper' => 0.0, 'mto_valor_unitario' => 0.0, 'mto_precio_unitario' => 0.0,
            'mto_base_igv' => 0.0, 'igv' => 0.0, 'total_impuestos' => 0.0, 'mto_valor_venta' => 0.0, 'total' => 0.0,
        ])];

        foreach (['mto_oper_gravadas', 'mto_oper_exoneradas', 'mto_oper_inafectas', 'mto_oper_gratuitas', 'mto_igv', 'mto_igv_gratuitas', 'icbper', 'total_impuestos', 'valor_venta', 'sub_total', 'mto_imp_venta'] as $campo) {
            $totales[$campo] = 0.0;
        }

        return $totales;
    }

    /** @param array<string, mixed> $datos */
    private function registrar(
        EmitirNotaDTO $dto,
        array $datos,
        Comprobante $afectado,
        Serie $serie,
        Sucursal $sucursal,
        ConfiguracionEmpresa $configuracion,
        int $userId,
    ): Comprobante {
        $correlativo = Serie::query()->lockForUpdate()->findOrFail($serie->id)->incrementNumber();
        $datos = ['serie' => $serie->codigo_serie, 'correlativo' => $correlativo] + $datos;

        return $this->facturacion->crearRegistro($datos, [
            'empresa_id' => $sucursal->empresa_id,
            'sucursal_id' => $sucursal->id,
            'serie_id' => $serie->id,
            'user_id' => $userId,
            'cliente_id' => $afectado->cliente_id,
            'clave_emision' => $dto->clave_emision,
            'comprobante_afectado_id' => $afectado->id,
            'motivo_codigo' => $dto->motivo_codigo,
            'motivo_descripcion' => $dto->motivo_descripcion,
            'metodo_emision' => $configuracion->metodo_emision,
            'entorno' => $configuracion->tipo_envio,
            'nombre_archivo' => implode('-', [$sucursal->empresa->ruc, $datos['tipo_doc'], $serie->codigo_serie, $correlativo]),
        ]);
    }

    /** @throws ValidationException */
    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
