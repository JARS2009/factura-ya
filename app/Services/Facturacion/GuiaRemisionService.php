<?php

declare(strict_types=1);

namespace App\Services\Facturacion;

use App\Contracts\EmisorGuia;
use App\DTOs\Facturacion\EmitirGuiaDTO;
use App\DTOs\Facturacion\ResultadoEnvio;
use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use App\Models\GuiaRemision;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Services\Facturacion\Pse\FacturaloGuiaService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Registra guías de remisión de remitente y las envía por el método de la empresa.
 * Mismas reglas de numeración que los comprobantes; las guías no descuentan de la bolsa.
 */
class GuiaRemisionService
{
    /** Motivos en los que quien recibe es la propia empresa (regla SUNAT 2554). */
    public const DESTINATARIO_PROPIO = ['02', '04', '07', '18'];

    private const MINUTOS_ENVIO_ABANDONADO = 2;

    public function __construct(
        private readonly GuiaSunatService $sunat,
        private readonly FacturaloGuiaService $pse,
    ) {}

    public function emisorPara(string $metodo): EmisorGuia
    {
        return $metodo === ConfiguracionEmpresa::METODO_PSE ? $this->pse : $this->sunat;
    }

    /** @return array<int, string> */
    public function impedimentos(Sucursal $sucursal): array
    {
        $configuracion = $sucursal->empresa?->configuracion;

        if (! $configuracion) {
            return ['La empresa no tiene configuración de facturación electrónica.'];
        }

        if (! $configuracion->guia_activo) {
            return ['Activa las guías de remisión en la configuración de la empresa.'];
        }

        return $this->emisorPara($configuracion->metodo_emision ?? ConfiguracionEmpresa::METODO_CERTIFICADO)
            ->faltantes($configuracion, $sucursal, $configuracion->tipo_envio);
    }

    /** @throws ValidationException */
    public function emitir(EmitirGuiaDTO $dto, int $sucursalId, int $userId, string $metodo): GuiaRemision
    {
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
        $serie = Serie::query()
            ->where('sucursal_id', $sucursalId)
            ->where('tipo_documento', Serie::TIPO_GUIA_REMISION)
            ->where('estado', 'activo')
            ->findOrFail($dto->serie_id);

        if (! preg_match('/^T[A-Z0-9]{3}$/', $serie->codigo_serie)) {
            $this->fallar('serie_id', "La serie {$serie->codigo_serie} no es válida: la guía de remitente usa 4 caracteres y empieza con T.");
        }

        $referencia = $this->referencia($dto, $sucursalId);
        $datos = $this->prepararDatos($dto, $sucursal, $referencia);

        try {
            $guia = DB::transaction(function () use ($dto, $datos, $serie, $sucursal, $configuracion, $referencia, $userId): GuiaRemision {
                $correlativo = Serie::query()->lockForUpdate()->findOrFail($serie->id)->incrementNumber();
                $datos = ['serie' => $serie->codigo_serie, 'correlativo' => $correlativo] + $datos;

                return GuiaRemision::create([
                    'empresa_id' => $sucursal->empresa_id,
                    'sucursal_id' => $sucursal->id,
                    'serie_id' => $serie->id,
                    'user_id' => $userId,
                    'comprobante_id' => $referencia?->id,
                    'clave_emision' => $dto->clave_emision,
                    'serie' => $serie->codigo_serie,
                    'correlativo' => $correlativo,
                    'fecha_emision' => $datos['fecha_emision'],
                    'fecha_traslado' => $datos['fecha_traslado'],
                    'destinatario_tipo_documento' => $datos['destinatario']['tipo_documento'],
                    'destinatario_numero_documento' => $datos['destinatario']['numero_documento'],
                    'destinatario_nombre' => $datos['destinatario']['nombre'],
                    'motivo_traslado' => $datos['motivo'],
                    'modalidad' => $datos['modalidad'],
                    'peso_total' => $datos['peso_total'],
                    'datos_emision' => $datos,
                    'metodo_emision' => $configuracion->metodo_emision,
                    'entorno' => $configuracion->tipo_envio,
                    'estado' => Comprobante::ESTADO_PENDIENTE,
                    'nombre_archivo' => implode('-', [$sucursal->empresa->ruc, '09', $serie->codigo_serie, $correlativo]),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return $this->porClave($dto->clave_emision, $sucursalId)
                ?? $this->fallar('serie_id', "Ya existe una guía con el siguiente número de la serie {$serie->codigo_serie}: ajusta su número actual.");
        }

        return $this->despachar($guia, $configuracion);
    }

    /** @throws ValidationException */
    public function reintentar(GuiaRemision $guia, string $metodo): GuiaRemision
    {
        if ($guia->estado !== Comprobante::ESTADO_PENDIENTE) {
            $this->fallar('emision', 'Esta guía ya tiene una respuesta definitiva.');
        }

        if ($guia->metodo_emision !== $metodo) {
            $this->fallar('emision', 'La guía se generó con el otro método de emisión.');
        }

        $configuracion = $guia->sucursal->empresa?->configuracion;

        if (! $configuracion) {
            $this->fallar('emision', 'La empresa no tiene configuración de facturación electrónica.');
        }

        $faltantes = $this->emisorPara($metodo)->faltantes($configuracion, $guia->sucursal, $guia->entorno);

        if ($faltantes !== []) {
            $this->fallar('emision', implode(' ', $faltantes));
        }

        return $this->despachar($guia, $configuracion);
    }

    /** Solo cambia guías que siguen pendientes. */
    public function aplicarResultado(GuiaRemision $guia, ResultadoEnvio $resultado): GuiaRemision
    {
        $carpeta = "guias/{$guia->empresa_id}/{$guia->entorno}";
        $archivos = [];

        if ($resultado->xml !== null) {
            $archivos['xml_path'] = "{$carpeta}/{$guia->nombre_archivo}.xml";
            Storage::disk('local')->put($archivos['xml_path'], $resultado->xml);
        }

        if ($resultado->cdrZip !== null) {
            $archivos['cdr_path'] = "{$carpeta}/R-{$guia->nombre_archivo}.zip";
            Storage::disk('local')->put($archivos['cdr_path'], $resultado->cdrZip);
        }

        return DB::transaction(function () use ($guia, $resultado, $archivos): GuiaRemision {
            $actual = GuiaRemision::query()->lockForUpdate()->findOrFail($guia->id);

            if ($actual->estado !== Comprobante::ESTADO_PENDIENTE) {
                return $actual;
            }

            $actual->update($archivos + [
                'estado' => $resultado->estado,
                'ticket' => $resultado->ticket ?? $actual->ticket,
                'sunat_codigo' => $resultado->codigo !== null ? mb_substr($resultado->codigo, 0, 20) : null,
                'sunat_mensaje' => $resultado->mensaje,
                'sunat_notas' => $resultado->notas ?: null,
                'hash' => $resultado->hash ?? $actual->hash,
                'contenido_qr' => $resultado->contenidoQr ?? $actual->contenido_qr,
                'facturalo_documento_id' => $resultado->facturaloDocumentoId ?? $actual->facturalo_documento_id,
                'enviando_desde' => null,
                'respondido_at' => $resultado->estado === Comprobante::ESTADO_PENDIENTE ? null : now(),
            ]);

            return $actual;
        });
    }

    /** @return LengthAwarePaginator<int, GuiaRemision> */
    public function listado(int $sucursalId): LengthAwarePaginator
    {
        return GuiaRemision::query()->where('sucursal_id', $sucursalId)->latest('id')->paginate(20);
    }

    private function despachar(GuiaRemision $guia, ConfiguracionEmpresa $configuracion): GuiaRemision
    {
        $reservada = GuiaRemision::query()
            ->whereKey($guia->id)
            ->where('estado', Comprobante::ESTADO_PENDIENTE)
            ->where(fn ($q) => $q
                ->whereNull('enviando_desde')
                ->orWhere('enviando_desde', '<', now()->subMinutes(self::MINUTOS_ENVIO_ABANDONADO)))
            ->update(['enviando_desde' => now()]);

        if ($reservada === 0) {
            return $guia->refresh();
        }

        try {
            $resultado = $this->emisorPara($guia->metodo_emision)->enviar($guia->refresh(), $configuracion);
        } catch (Throwable $e) {
            Log::error('Error al enviar una guía de remisión', ['guia_id' => $guia->id, 'error' => $e->getMessage()]);

            $resultado = ResultadoEnvio::pendiente(null, $e::class === RuntimeException::class ? $e->getMessage() : 'No se pudo completar el envío.');
        }

        return $this->aplicarResultado($guia, $resultado);
    }

    private function porClave(string $clave, int $sucursalId): ?GuiaRemision
    {
        return GuiaRemision::query()->where('sucursal_id', $sucursalId)->where('clave_emision', $clave)->first();
    }

    private function referencia(EmitirGuiaDTO $dto, int $sucursalId): ?Comprobante
    {
        if (! $dto->comprobante_id) {
            return null;
        }

        $comprobante = Comprobante::query()
            ->where('sucursal_id', $sucursalId)
            ->whereIn('tipo_documento', [Comprobante::TIPO_FACTURA, Comprobante::TIPO_BOLETA])
            ->where('estado', Comprobante::ESTADO_ACEPTADO)
            ->find($dto->comprobante_id);

        return $comprobante ?? $this->fallar('comprobante_id', 'La boleta o factura debe estar aceptada y ser de esta sucursal.');
    }

    /** @return array<string, mixed> */
    private function prepararDatos(EmitirGuiaDTO $dto, Sucursal $sucursal, ?Comprobante $referencia): array
    {
        $datos = $dto->datos;
        $empresa = $sucursal->empresa;

        if (in_array($datos['motivo'], self::DESTINATARIO_PROPIO, true)) {
            $datos['destinatario'] = [
                'tipo_documento' => '6',
                'numero_documento' => $empresa->ruc,
                'nombre' => $empresa->razon_social ?: $empresa->nombre,
            ];
        } elseif ($datos['destinatario']['numero_documento'] === $empresa->ruc && $datos['motivo'] !== '13') {
            $this->fallar('destinatario.numero_documento', 'Con este motivo el destinatario no puede ser tu propia empresa.');
        }

        $motivo = (string) config('facturacion.guias.motivos')[$datos['motivo']];

        return [
            'fecha_emision' => now()->format('Y-m-d H:i:s'),
            'motivo_nombre' => $datos['motivo'] === '13' ? $datos['descripcion_motivo'] : $motivo,
            'documentos_relacionados' => $referencia ? [[
                'tipo' => $referencia->tipo_documento,
                'descripcion' => $referencia->esFactura() ? 'Factura' : 'Boleta de Venta',
                'numero' => "{$referencia->serie}-{$referencia->correlativo}",
                'emisor' => $empresa->ruc,
            ]] : [],
        ] + $datos;
    }

    /** @throws ValidationException */
    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
