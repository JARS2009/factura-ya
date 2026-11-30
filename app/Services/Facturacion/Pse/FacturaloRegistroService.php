<?php

declare(strict_types=1);

namespace App\Services\Facturacion\Pse;

use App\Models\ConfiguracionEmpresa;
use App\Models\Empresa;
use App\Models\PlatformSetting;
use App\Models\Sucursal;
use App\Services\Platform\PlatformSettingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/** Registro de la empresa en Facturalo y Alta PSE ante SUNAT. */
class FacturaloRegistroService
{
    /** Margen sobre los 210 s de la API para considerar abandonada una solicitud. */
    private const MINUTOS_ALTA_ABANDONADA = 5;

    public function __construct(
        private readonly FacturaloClient $client,
        private readonly PlatformSettingService $settings,
    ) {}

    /**
     * Estado que puede ver el navegador: nunca tokens ni secretos.
     *
     * @return array{disponible: bool, registrada: bool, estado: string|null, mensaje: string|null, fecha_inicio: string|null, vigente: bool}
     */
    public function estadoPublico(?ConfiguracionEmpresa $configuracion): array
    {
        return [
            'disponible' => $this->settings->token(PlatformSetting::FACTURALO_TOKEN) !== '',
            'registrada' => (bool) $configuracion?->facturalo_empresa_id,
            'estado' => $configuracion?->facturalo_pse_estado,
            'mensaje' => $configuracion?->facturalo_pse_mensaje,
            'fecha_inicio' => $configuracion?->facturalo_pse_fecha_inicio?->toDateString(),
            'vigente' => (bool) $configuracion?->pseVigente(),
        ];
    }

    /**
     * @return array<int, string> advertencias del webhook o de sucursales que no se pudieron sincronizar
     *
     * @throws ConnectionException
     * @throws FacturaloException
     * @throws InvalidArgumentException
     */
    public function registrarEmpresa(Empresa $empresa, ?string $webhookDemo = null, ?string $webhookProduccion = null): array
    {
        $configuracion = $empresa->configuracion()->firstOrCreate(['empresa_id' => $empresa->id]);
        $principal = $this->sucursalPrincipal($empresa);

        if (! $configuracion->facturalo_empresa_id) {
            $respuesta = $this->client->cuenta('POST', 'empresas', [
                'empresa' => ['ruc' => $empresa->ruc, 'nombre' => $empresa->razon_social ?: $empresa->nombre]
                    + $this->ubicacion($principal, $empresa),
            ]);

            $datos = $respuesta['data']['empresa'] ?? [];

            if (empty($datos['id']) || empty($datos['claves']['demo']['token'])) {
                throw new FacturaloException('Facturalo no devolvió los datos de la empresa creada.');
            }

            // Facturalo no vuelve a mostrar los tokens: se guardan apenas llegan.
            $configuracion->update([
                'facturalo_empresa_id' => $datos['id'],
                'facturalo_token_demo' => $datos['claves']['demo']['token'],
                'facturalo_token_produccion' => $datos['claves']['prod']['token'] ?? null,
                'facturalo_webhook_secret_demo' => $datos['claves']['demo']['webhookSecret'] ?? null,
                'facturalo_webhook_secret_produccion' => $datos['claves']['prod']['webhookSecret'] ?? null,
            ]);
        }

        $advertencias = $this->configurarWebhook($configuracion, $webhookDemo, $webhookProduccion);

        return [...$advertencias, ...$this->sincronizarEstablecimientos($empresa, $configuracion, $principal)];
    }

    /**
     * Facturalo avisa aquí las respuestas que no llegan en la misma petición.
     *
     * @return array<int, string>
     */
    private function configurarWebhook(ConfiguracionEmpresa $configuracion, ?string $demo, ?string $produccion): array
    {
        if (! $demo || ! $produccion || ! str_starts_with($demo, 'https://')) {
            return [];
        }

        try {
            $this->client->cuenta('PATCH', "empresas/{$configuracion->facturalo_empresa_id}/webhook", [
                'webhook' => ['demo' => $demo, 'prod' => $produccion],
            ]);
        } catch (FacturaloException $e) {
            return ["No se pudo configurar el aviso de respuestas (webhook): {$e->getMessage()}"];
        }

        return [];
    }

    /**
     * Reserva la solicitud para que no se lancen dos altas a la vez.
     *
     * @throws InvalidArgumentException
     */
    public function iniciarAlta(ConfiguracionEmpresa $configuracion, ?string $fechaInicio): void
    {
        if (! $configuracion->facturalo_empresa_id) {
            throw new InvalidArgumentException('Primero registra la empresa en Facturalo.');
        }

        $reservada = ConfiguracionEmpresa::query()
            ->whereKey($configuracion->id)
            ->where(fn ($q) => $q
                ->whereNull('facturalo_pse_estado')
                ->orWhere('facturalo_pse_estado', '!=', ConfiguracionEmpresa::PSE_PROCESANDO)
                ->orWhere('facturalo_pse_solicitado_at', '<', now()->subMinutes(self::MINUTOS_ALTA_ABANDONADA)))
            ->update([
                'facturalo_pse_estado' => ConfiguracionEmpresa::PSE_PROCESANDO,
                'facturalo_pse_mensaje' => 'Registrando el PSE en SUNAT. Puede tardar hasta 3 minutos.',
                'facturalo_pse_fecha_inicio' => $fechaInicio,
                'facturalo_pse_solicitado_at' => now(),
            ]);

        if ($reservada === 0) {
            throw new InvalidArgumentException('Ya hay un Alta PSE en proceso para esta empresa.');
        }
    }

    public function procesarAlta(
        ConfiguracionEmpresa $configuracion,
        #[\SensitiveParameter] string $usuario,
        #[\SensitiveParameter] string $clave,
        ?string $fechaInicio,
    ): void {
        try {
            $respuesta = $this->client->altaPse((string) $configuracion->facturalo_empresa_id, $usuario, $clave, $fechaInicio);
            $estado = (string) ($respuesta['estado'] ?? 'error_sunat');
            $fecha = $respuesta['data']['fechaInicio'] ?? $respuesta['data']['empresa']['firma']['pse']['fechaInicio'] ?? null;

            $configuracion->update([
                'facturalo_pse_estado' => $estado,
                'facturalo_pse_mensaje' => mb_substr((string) ($respuesta['message'] ?? ''), 0, 500),
                // `ya_vigente` puede no traer fecha: la solicitada no aplica porque el PSE ya estaba activo.
                'facturalo_pse_fecha_inicio' => $fecha
                    ? $this->parsearFecha((string) $fecha)
                    : ($estado === 'ya_vigente' ? null : $configuracion->facturalo_pse_fecha_inicio),
            ]);
        } catch (ConnectionException) {
            // La operación pudo completarse en SUNAT; repetirla es seguro porque responde `ya_vigente`.
            $this->registrarFallo($configuracion, 'Facturalo no respondió a tiempo. Vuelve a intentarlo: si ya quedó registrado aparecerá como vigente.');
        } catch (Throwable $e) {
            Log::error('Error en Alta PSE', ['empresa_id' => $configuracion->empresa_id, 'error' => $e->getMessage()]);
            $this->registrarFallo($configuracion, $e instanceof FacturaloException ? $e->getMessage() : 'No se pudo completar el Alta PSE.');
        }
    }

    /**
     * Habilita en Facturalo el token de producción de la empresa.
     *
     * @throws ConnectionException
     * @throws FacturaloException
     */
    public function activarProduccion(ConfiguracionEmpresa $configuracion): void
    {
        $this->client->cuenta('PATCH', "empresas/{$configuracion->facturalo_empresa_id}", [
            'empresa' => ['produccion' => true],
        ]);
    }

    private function registrarFallo(ConfiguracionEmpresa $configuracion, string $mensaje): void
    {
        $configuracion->update([
            'facturalo_pse_estado' => ConfiguracionEmpresa::PSE_ERROR,
            'facturalo_pse_mensaje' => mb_substr($mensaje, 0, 500),
        ]);
    }

    /** @return array<int, string> */
    private function sincronizarEstablecimientos(Empresa $empresa, ConfiguracionEmpresa $configuracion, Sucursal $principal): array
    {
        $ruta = "empresas/{$configuracion->facturalo_empresa_id}/establecimientos";
        $respuesta = $this->client->cuenta('GET', $ruta);
        $remotos = new Collection((array) data_get($respuesta, 'data.establecimientos', []));
        $advertencias = [];

        $remotoPrincipal = $remotos->firstWhere('esPrincipal', true);

        if ($remotoPrincipal && ! $principal->facturalo_establecimiento_id) {
            $principal->update(['facturalo_establecimiento_id' => $remotoPrincipal['id']]);
        }

        $sucursales = $empresa->sucursales()->whereKeyNot($principal->id)->whereNull('facturalo_establecimiento_id')->get();

        foreach ($sucursales as $sucursal) {
            $existente = $remotos->first(fn ($remoto) => mb_strtoupper((string) $remoto['nombre']) === mb_strtoupper($sucursal->nombre));

            if ($existente) {
                $sucursal->update(['facturalo_establecimiento_id' => $existente['id']]);

                continue;
            }

            try {
                $datos = ['nombre' => $sucursal->nombre] + $this->ubicacion($sucursal, $empresa);

                if (preg_match('/^\d{4}$/', (string) $sucursal->cod_local) && $sucursal->cod_local !== '0000') {
                    $datos['codigoSunat'] = $sucursal->cod_local;
                }

                $creado = $this->client->cuenta('POST', $ruta, ['establecimiento' => $datos]);
                $sucursal->update(['facturalo_establecimiento_id' => $creado['data']['establecimiento']['id'] ?? null]);
            } catch (InvalidArgumentException|FacturaloException $e) {
                $advertencias[] = "Sucursal {$sucursal->nombre}: {$e->getMessage()}";
            }
        }

        return $advertencias;
    }

    private function sucursalPrincipal(Empresa $empresa): Sucursal
    {
        return $empresa->sucursales()->orderByDesc('es_principal')->orderBy('id')->first()
            ?? throw new InvalidArgumentException('La empresa no tiene sucursales.');
    }

    /** @return array<string, string> */
    private function ubicacion(Sucursal $sucursal, Empresa $empresa): array
    {
        $datos = [
            'direccion' => (string) ($sucursal->direccion ?: $empresa->direccion),
            'departamento' => (string) $sucursal->departamento,
            'provincia' => (string) $sucursal->provincia,
            'distrito' => (string) $sucursal->distrito,
            'codigoPostal' => (string) $sucursal->ubigeo,
        ];

        $faltantes = array_filter($datos, static fn (string $valor): bool => trim($valor) === '');

        if ($faltantes !== [] || ! preg_match('/^\d{6}$/', $datos['codigoPostal'])) {
            throw new InvalidArgumentException("Completa dirección, departamento, provincia, distrito y ubigeo de 6 dígitos en la sucursal {$sucursal->nombre}.");
        }

        return $datos;
    }

    private function parsearFecha(string $fecha): string
    {
        $formato = preg_match('/^\d{2}-\d{2}-\d{4}$/', $fecha) ? 'd-m-Y' : 'Y-m-d';

        return CarbonImmutable::createFromFormat($formato, $fecha)->format('Y-m-d');
    }
}
