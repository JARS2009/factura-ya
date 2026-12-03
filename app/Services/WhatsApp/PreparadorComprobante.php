<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\MetodoPago;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\WhatsappSolicitud;
use App\Services\Context\ContextService;
use App\Services\Facturacion\FacturacionService;
use App\Services\Sunat\ApiPeruService;
use Illuminate\Support\Str;

/**
 * Convierte lo que entendió la IA en un comprobante listo para emitir y lo deja esperando la
 * confirmación del usuario. Todo lo que la IA no puede saber (serie, cliente, IGV) sale del
 * sistema; si falta algo, se le pregunta al usuario en vez de suponerlo.
 */
class PreparadorComprobante
{
    public function __construct(
        private readonly ContextService $contexto,
        private readonly FacturacionService $facturacion,
        private readonly ApiPeruService $apiPeru,
    ) {}

    /**
     * @param  array{tipo_documento: string, cliente_documento: string, items: list<array{descripcion: string, cantidad: float, precio_unitario: float, es_servicio: bool, unidad_medida: string}>, observaciones: string}  $pedido
     * @return WhatsappSolicitud|string La solicitud creada, o lo que falta para crearla.
     */
    public function preparar(User $user, array $pedido): WhatsappSolicitud|string
    {
        $sucursal = $this->sucursalPara($user);

        if (! $sucursal) {
            return 'No encontré una sucursal con facturación electrónica activa para tu usuario. Revísalo en FactuNext.';
        }

        if ($impedimentos = $this->facturacion->impedimentos($sucursal)) {
            return "Todavía no se puede emitir desde *{$sucursal->nombre}*: ".implode(' ', $impedimentos);
        }

        if ($pedido['items'] === []) {
            return '¿Qué producto o servicio quieres facturar? Dime la descripción, la cantidad y el precio.';
        }

        foreach ($pedido['items'] as $item) {
            if ($item['cantidad'] <= 0 || $item['precio_unitario'] <= 0) {
                return "¿Cuál es el precio de *{$item['descripcion']}*? Dímelo con IGV incluido.";
            }
        }

        $esFactura = $pedido['tipo_documento'] === 'factura';
        $cliente = $this->cliente($pedido['cliente_documento'], $esFactura);

        if (is_string($cliente)) {
            return $cliente;
        }

        $serie = Serie::query()
            ->where('sucursal_id', $sucursal->id)
            ->where('tipo_documento', $esFactura ? Serie::TIPO_FACTURA : Serie::TIPO_BOLETA)
            ->where('estado', 'activo')
            ->where('codigo_serie', 'like', ($esFactura ? 'F' : 'B').'%')
            ->orderBy('codigo_serie')
            ->first();

        if (! $serie) {
            return 'La sucursal *'.$sucursal->nombre.'* no tiene una serie activa de '.($esFactura ? 'facturas' : 'boletas').'.';
        }

        $metodoPago = MetodoPago::query()->where('is_active', true)->orderByRaw("CASE WHEN nombre = 'Efectivo' THEN 0 ELSE 1 END")->orderBy('id')->first();

        if (! $metodoPago) {
            return 'No hay métodos de pago activos en FactuNext.';
        }

        $total = round(array_sum(array_map(static fn (array $i): float => round($i['cantidad'] * $i['precio_unitario'], 2), $pedido['items'])), 2);
        $maximoSinDocumento = (float) config('facturacion.boleta_maximo_sin_documento');

        if ($cliente['tipo_documento'] === Cliente::DOC_SIN_DOCUMENTO && $total > $maximoSinDocumento) {
            return sprintf('Las boletas de más de S/ %.2f deben identificar al cliente. ¿Cuál es su DNI?', $maximoSinDocumento);
        }

        $datos = [
            'clave_emision' => (string) Str::uuid(),
            'tipo_documento' => $esFactura ? Comprobante::TIPO_FACTURA : Comprobante::TIPO_BOLETA,
            'serie_id' => $serie->id,
            'moneda' => 'PEN',
            'forma_pago' => Comprobante::FORMA_CONTADO,
            'metodo_pago_id' => $metodoPago->id,
            'cliente' => $cliente,
            'items' => array_map(static fn (array $i): array => [
                'descripcion' => $i['descripcion'],
                'unidad_medida' => $i['unidad_medida'],
                'cantidad' => $i['cantidad'],
                'precio_unitario' => $i['precio_unitario'],
                'tipo_afectacion_igv' => '10',
            ], $pedido['items']),
            'observaciones' => $pedido['observaciones'] !== '' ? $pedido['observaciones'] : null,
        ];

        $porcentajeIgv = (float) ($sucursal->empresa->configuracion->igv ?? 18);

        return WhatsappSolicitud::query()->create([
            'user_id' => $user->id,
            'sucursal_id' => $sucursal->id,
            'tipo' => WhatsappSolicitud::TIPO_COMPROBANTE,
            'estado' => WhatsappSolicitud::ESTADO_PENDIENTE,
            'datos' => $datos,
            'resumen' => $this->resumen($datos, $serie, $sucursal, $total, $porcentajeIgv, $metodoPago->nombre),
            'expira_at' => now()->addMinutes(WhatsappSolicitud::MINUTOS_VIGENCIA),
        ]);
    }

    /**
     * La sucursal desde la que emite por WhatsApp: la principal de su primera empresa con
     * facturación electrónica, entre las que su rol le permite usar.
     */
    public function sucursalPara(User $user): ?Sucursal
    {
        foreach ($this->contexto->getEmpresasDisponibles($user) as $empresa) {
            if (! $empresa->configuracion?->fe_activo) {
                continue;
            }

            $sucursal = $this->contexto->getSucursalesDisponibles($user, $empresa->id)
                ->sortByDesc('es_principal')
                ->first();

            if ($sucursal) {
                return $sucursal->load('empresa.configuracion');
            }
        }

        return null;
    }

    /**
     * Cliente del catálogo o de SUNAT/RENIEC. Nunca se emite a un documento que no existe.
     *
     * @return array{tipo_documento: string, numero_documento: string|null, nombre: string|null, direccion: string|null}|string
     */
    public function cliente(string $documento, bool $esFactura): array|string
    {
        if ($esFactura && strlen($documento) !== 11) {
            return $documento === ''
                ? '¿A qué RUC emito la factura? Envíame los 11 dígitos.'
                : "El RUC debe tener 11 dígitos y recibí *{$documento}* (".strlen($documento).'). ¿Me lo confirmas completo?';
        }

        if ($documento === '') {
            return ['tipo_documento' => Cliente::DOC_SIN_DOCUMENTO, 'numero_documento' => null, 'nombre' => null, 'direccion' => null];
        }

        $tipo = match (strlen($documento)) {
            11 => Cliente::DOC_RUC,
            8 => Cliente::DOC_DNI,
            default => null,
        };

        if ($tipo === null) {
            return "No reconozco el documento *{$documento}*: el DNI tiene 8 dígitos y el RUC 11.";
        }

        $registrado = Cliente::query()->where('tipo_documento', $tipo)->where('numero_documento', $documento)->first();

        if ($registrado) {
            return ['tipo_documento' => $tipo, 'numero_documento' => $documento, 'nombre' => $registrado->nombre, 'direccion' => $registrado->direccion];
        }

        if ($tipo === Cliente::DOC_RUC) {
            $consulta = $this->apiPeru->consultarRuc($documento);
            $nombre = $consulta['data']['nombre_o_razon_social'] ?? null;
            $direccion = $consulta['data']['direccion_completa'] ?? $consulta['data']['direccion'] ?? null;
        } else {
            $consulta = $this->apiPeru->consultarDni($documento);
            $datos = $consulta['data'] ?? [];
            $nombre = $datos['nombre_completo'] ?? trim(implode(' ', array_filter([$datos['nombres'] ?? null, $datos['apellido_paterno'] ?? null, $datos['apellido_materno'] ?? null])));
            $direccion = null;
        }

        if (! $consulta['success'] || ! is_string($nombre) || trim($nombre) === '') {
            return 'No encontré el '.($tipo === Cliente::DOC_RUC ? 'RUC' : 'DNI')." *{$documento}*. Revisa el número y vuelve a enviarlo.";
        }

        return [
            'tipo_documento' => $tipo,
            'numero_documento' => $documento,
            'nombre' => mb_substr(trim($nombre), 0, 200),
            'direccion' => is_string($direccion) && trim($direccion) !== '' && trim($direccion) !== '-' ? mb_substr(trim($direccion), 0, 200) : null,
        ];
    }

    /** @param array<string, mixed> $datos */
    private function resumen(array $datos, Serie $serie, Sucursal $sucursal, float $total, float $porcentajeIgv, string $metodoPago): string
    {
        $esFactura = $datos['tipo_documento'] === Comprobante::TIPO_FACTURA;
        $cliente = $datos['cliente'];
        $base = round($total / (1 + $porcentajeIgv / 100), 2);
        $lineas = [
            '📄 *'.($esFactura ? 'FACTURA' : 'BOLETA')." {$serie->codigo_serie}* (siguiente número)",
            "🏢 {$sucursal->empresa->nombre} · {$sucursal->nombre}",
            '',
            '👤 *Cliente:* '.($cliente['numero_documento'] === null
                ? 'CLIENTES VARIOS'
                : ($cliente['tipo_documento'] === Cliente::DOC_RUC ? 'RUC' : 'DNI')." {$cliente['numero_documento']}\n{$cliente['nombre']}"),
            '',
            '🧾 *Detalle:*',
        ];

        foreach ($datos['items'] as $item) {
            $lineas[] = sprintf('• %s × %s — S/ %s', self::cantidad($item['cantidad']), $item['descripcion'], number_format(round($item['cantidad'] * $item['precio_unitario'], 2), 2));
        }

        $lineas[] = '';
        $lineas[] = sprintf('Op. gravada: S/ %s', number_format($base, 2));
        $lineas[] = sprintf('IGV (%s%%): S/ %s', rtrim(rtrim(number_format($porcentajeIgv, 2), '0'), '.'), number_format($total - $base, 2));
        $lineas[] = sprintf('*TOTAL: S/ %s*', number_format($total, 2));
        $lineas[] = "💳 Contado · {$metodoPago}";

        if ($datos['observaciones']) {
            $lineas[] = "📝 {$datos['observaciones']}";
        }

        return implode("\n", $lineas);
    }

    public static function cantidad(float $cantidad): string
    {
        return rtrim(rtrim(number_format($cantidad, 3, '.', ''), '0'), '.');
    }
}
