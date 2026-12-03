<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\Cliente;
use App\Models\Comprobante;
use App\Models\Producto;
use App\Models\Serie;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\WhatsappSolicitud;
use App\Services\Context\ContextService;
use App\Services\Facturacion\GuiaRemisionService;
use App\Services\Sunat\ApiPeruService;
use App\Services\Sunat\ConsultaGuiaService;
use Illuminate\Support\Str;

/**
 * Guía de remisión de remitente pedida por WhatsApp. Lo que el usuario no dijo y el sistema
 * puede saber se completa (partida en su sucursal, llegada en la dirección fiscal del
 * destinatario, bienes de la factura); lo demás se le pide en un solo mensaje. Como la IA ve
 * la conversación, el siguiente mensaje completa el mismo pedido.
 */
class PreparadorGuia
{
    /** Motivos que piden datos que no se toman por WhatsApp (tercero, código de local). */
    private const SOLO_EN_EL_SISTEMA = ['02', '03', '04', '07'];

    public function __construct(
        private readonly PreparadorComprobante $comprobantes,
        private readonly GuiaRemisionService $guias,
        private readonly ApiPeruService $apiPeru,
        private readonly ConsultaGuiaService $consultas,
        private readonly ContextService $contexto,
    ) {}

    /**
     * @param  array{cliente_documento: string, documento_referencia: string, items: list<array{descripcion: string, cantidad: float, precio_unitario: float, es_servicio: bool, unidad_medida: string}>, guia: array{motivo_traslado: string, descripcion_motivo: string, modalidad: string, fecha_traslado: string, peso_total_kg: float, numero_bultos: int, llegada_direccion: string, llegada_ubigeo: string, vehiculo_m1l: bool, vehiculo_placa: string, conductor_documento: string, conductor_licencia: string, transportista_ruc: string}, observaciones: string}  $pedido
     * @return WhatsappSolicitud|string La solicitud creada, o lo que falta para crearla.
     */
    public function preparar(User $user, array $pedido): WhatsappSolicitud|string
    {
        $g = $pedido['guia'];
        $motivos = (array) config('facturacion.guias.motivos');
        $motivo = $g['motivo_traslado'];

        if (! isset($motivos[$motivo])) {
            $motivo = '01';
        }

        if (in_array($motivo, self::SOLO_EN_EL_SISTEMA, true)) {
            return 'Las guías por «'.$motivos[$motivo].'» piden datos que solo se registran en FactuNext: emítela desde *Guías de remisión*.';
        }

        $referencia = $this->referencia($user, $pedido['documento_referencia']);

        if ($pedido['documento_referencia'] !== '' && ! $referencia) {
            return "No encontré la factura o boleta *{$pedido['documento_referencia']}* aceptada en tus sucursales.";
        }

        $sucursal = $referencia
            ? Sucursal::query()->with('empresa.configuracion')->findOrFail($referencia->sucursal_id)
            : $this->comprobantes->sucursalPara($user);

        if (! $sucursal) {
            return 'No encontré una sucursal con facturación electrónica activa para tu usuario.';
        }

        if ($impedimentos = $this->guias->impedimentos($sucursal)) {
            return "Todavía no se pueden emitir guías desde *{$sucursal->nombre}*: ".implode(' ', $impedimentos);
        }

        $serie = Serie::query()
            ->where('sucursal_id', $sucursal->id)
            ->where('tipo_documento', Serie::TIPO_GUIA_REMISION)
            ->where('estado', 'activo')
            ->where('codigo_serie', 'like', 'T%')
            ->orderBy('codigo_serie')
            ->first();

        if (! $serie) {
            return "La sucursal *{$sucursal->nombre}* no tiene una serie activa de guías (por ejemplo T001).";
        }

        if (! preg_match('/^\d{6}$/', (string) $sucursal->ubigeo) || blank($sucursal->direccion)) {
            return "Registra la dirección y el ubigeo de la sucursal *{$sucursal->nombre}*: son el punto de partida de la guía.";
        }

        $faltan = [];
        $propio = in_array($motivo, GuiaRemisionService::DESTINATARIO_PROPIO, true);

        // Destinatario: el que dijo o el cliente de la factura.
        $destinatario = null;

        if (! $propio) {
            $documento = $pedido['cliente_documento'] ?: (string) $referencia?->cliente_numero_documento;

            if ($documento === '' || $documento === '00000000') {
                $faltan[] = 'El *RUC o DNI del destinatario*.';
            } else {
                $cliente = $this->comprobantes->cliente($documento, false);

                if (is_string($cliente)) {
                    return $cliente;
                }

                $destinatario = $cliente;
            }
        }

        $items = $this->items($pedido['items'], $referencia);

        if ($items === []) {
            $faltan[] = 'Los *bienes* que trasladas, con su cantidad.';
        }

        $fecha = $g['fecha_traslado'] !== '' ? $g['fecha_traslado'] : now()->toDateString();

        if ($fecha < now()->toDateString()) {
            $faltan[] = 'Una *fecha de traslado* de hoy en adelante.';
        }

        if ($g['peso_total_kg'] <= 0) {
            $faltan[] = 'El *peso total* en kilos.';
        }

        $llegada = $this->llegada($g, $destinatario, $faltan);
        $transporte = $this->transporte($g, $faltan);

        if ($faltan !== []) {
            return "Para la guía de remisión me falta:\n".collect($faltan)->map(fn (string $f): string => "• {$f}")->implode("\n")
                ."\n\nEnvíamelo en un mensaje o audio y la preparo.";
        }

        $datos = [
            'clave_emision' => (string) Str::uuid(),
            'serie_id' => $serie->id,
            'comprobante_id' => $referencia?->id,
            'motivo_traslado' => $motivo,
            'descripcion_motivo' => $motivo === '13' ? ($g['descripcion_motivo'] ?: 'OTROS') : null,
            'fecha_traslado' => $fecha,
            'peso_total' => $g['peso_total_kg'],
            'numero_bultos' => $g['numero_bultos'] > 0 ? $g['numero_bultos'] : null,
            'partida' => ['ubigeo' => (string) $sucursal->ubigeo, 'direccion' => mb_substr((string) $sucursal->direccion, 0, 150)],
            'llegada' => $llegada,
            'destinatario' => $destinatario ? [
                'tipo_documento' => $destinatario['tipo_documento'],
                'numero_documento' => $destinatario['numero_documento'],
                'nombre' => $destinatario['nombre'],
            ] : null,
            'items' => $items,
            'observaciones' => $pedido['observaciones'] !== '' ? $pedido['observaciones'] : null,
        ] + $transporte;

        return WhatsappSolicitud::query()->create([
            'user_id' => $user->id,
            'sucursal_id' => $sucursal->id,
            'tipo' => WhatsappSolicitud::TIPO_GUIA,
            'estado' => WhatsappSolicitud::ESTADO_PENDIENTE,
            'datos' => $datos,
            'resumen' => $this->resumen($datos, $serie, $sucursal, (string) ($motivos[$motivo] ?? $motivo), $referencia),
            'expira_at' => now()->addMinutes(WhatsappSolicitud::MINUTOS_VIGENCIA),
        ]);
    }

    private function referencia(User $user, string $referencia): ?Comprobante
    {
        if (! preg_match('/^([A-Z0-9]{4})-(\d{1,8})$/', $referencia, $partes)) {
            return null;
        }

        $comprobante = Comprobante::query()
            ->whereIn('tipo_documento', [Comprobante::TIPO_FACTURA, Comprobante::TIPO_BOLETA])
            ->where('estado', Comprobante::ESTADO_ACEPTADO)
            ->where('serie', $partes[1])
            ->where('correlativo', (int) $partes[2])
            ->latest('id')
            ->first();

        if (! $comprobante) {
            return null;
        }

        $sucursal = $comprobante->sucursal()->firstOrFail();

        return $this->contexto
            ->getSucursalesDisponibles($user, $sucursal->empresa_id)
            ->contains('id', $sucursal->id) ? $comprobante : null;
    }

    /**
     * Los bienes que dijo o, si no dijo ninguno, los de la factura. Los servicios no van en guías.
     *
     * @param  list<array{descripcion: string, cantidad: float, precio_unitario: float, es_servicio: bool, unidad_medida: string}>  $pedidos
     * @return list<array{descripcion: string, unidad_medida: string, cantidad: float}>
     */
    private function items(array $pedidos, ?Comprobante $referencia): array
    {
        $lineas = $pedidos !== []
            ? array_map(static fn (array $i): array => ['descripcion' => $i['descripcion'], 'unidad_medida' => $i['unidad_medida'], 'cantidad' => $i['cantidad']], $pedidos)
            : array_map(static fn (array $d): array => [
                'descripcion' => (string) $d['descripcion'],
                'unidad_medida' => (string) $d['unidad_medida'],
                'cantidad' => (float) $d['cantidad'],
            ], (array) ($referencia?->datos_emision['detalles'] ?? []));

        return array_values(array_filter(
            $lineas,
            static fn (array $l): bool => $l['cantidad'] > 0 && ! Producto::esUnidadDeServicio($l['unidad_medida']),
        ));
    }

    /**
     * Donde llega: la dirección que dijo, o el domicilio fiscal del destinatario con RUC.
     *
     * @param  array{llegada_direccion: string, llegada_ubigeo: string}  $g
     * @param  array{tipo_documento: string, numero_documento: string|null, nombre: string|null, direccion: string|null}|null  $destinatario
     * @param  list<string>  $faltan
     * @return array{ubigeo: string, direccion: string}|null
     */
    private function llegada(array $g, ?array $destinatario, array &$faltan): ?array
    {
        if ($g['llegada_direccion'] !== '') {
            if (! preg_match('/^\d{6}$/', $g['llegada_ubigeo'])) {
                $faltan[] = 'El *distrito, provincia y departamento* de la dirección de llegada.';

                return null;
            }

            return ['ubigeo' => $g['llegada_ubigeo'], 'direccion' => $g['llegada_direccion']];
        }

        if ($destinatario && $destinatario['tipo_documento'] === Cliente::DOC_RUC) {
            $fiscal = $this->consultas->establecimientos((string) $destinatario['numero_documento'])['direcciones'][0] ?? null;

            if ($fiscal && preg_match('/^\d{6}$/', $fiscal['ubigeo'])) {
                return ['ubigeo' => $fiscal['ubigeo'], 'direccion' => mb_substr($fiscal['direccion'], 0, 150)];
            }
        }

        $faltan[] = 'La *dirección de llegada* con su distrito, provincia y departamento.';

        return null;
    }

    /**
     * @param  array{modalidad: string, vehiculo_m1l: bool, vehiculo_placa: string, conductor_documento: string, conductor_licencia: string, transportista_ruc: string, fecha_traslado: string}  $g
     * @param  list<string>  $faltan
     * @return array<string, mixed>
     */
    private function transporte(array $g, array &$faltan): array
    {
        if ($g['modalidad'] === '') {
            $faltan[] = '¿El transporte es *privado* (tu vehículo) o *público* (una empresa de transporte)?';

            return [];
        }

        if ($g['modalidad'] === 'publico') {
            if (strlen($g['transportista_ruc']) !== 11) {
                $faltan[] = 'El *RUC de la empresa de transporte*.';

                return [];
            }

            $transportista = $this->apiPeru->consultarRuc($g['transportista_ruc']);
            $nombre = $transportista['data']['nombre_o_razon_social'] ?? null;

            if (! $transportista['success'] || ! is_string($nombre) || $nombre === '') {
                $faltan[] = "Un RUC de transportista válido (no encontré el {$g['transportista_ruc']}).";

                return [];
            }

            return [
                'modalidad' => '01',
                'fecha_entrega' => $g['fecha_traslado'] !== '' ? $g['fecha_traslado'] : now()->toDateString(),
                'transportista' => ['numero_documento' => $g['transportista_ruc'], 'nombre' => mb_substr($nombre, 0, 200)],
            ];
        }

        if ($g['vehiculo_m1l']) {
            return ['modalidad' => '02', 'vehiculo_m1l' => true];
        }

        if (! preg_match('/^[A-Z0-9]{6,8}$/', $g['vehiculo_placa'])) {
            $faltan[] = 'La *placa del vehículo*.';
        }

        if (! preg_match('/^[A-Z0-9]{9,10}$/', $g['conductor_licencia'])) {
            $faltan[] = 'La *licencia de conducir* del chofer (9 o 10 caracteres).';
        }

        $conductor = null;

        if (strlen($g['conductor_documento']) !== 8) {
            $faltan[] = 'El *DNI del conductor*.';
        } else {
            $persona = $this->apiPeru->consultarDni($g['conductor_documento']);
            $p = $persona['data'] ?? [];
            $apellidos = trim(implode(' ', array_filter([$p['apellido_paterno'] ?? null, $p['apellido_materno'] ?? null])));

            if (! $persona['success'] || blank($p['nombres'] ?? null) || $apellidos === '') {
                $faltan[] = "Un DNI de conductor válido (no encontré el {$g['conductor_documento']}).";
            } else {
                $conductor = [
                    'tipo_documento' => '1',
                    'numero_documento' => $g['conductor_documento'],
                    'nombres' => mb_substr((string) $p['nombres'], 0, 100),
                    'apellidos' => mb_substr($apellidos, 0, 100),
                    'licencia' => $g['conductor_licencia'],
                ];
            }
        }

        return ['modalidad' => '02', 'vehiculo_m1l' => false, 'vehiculo_placa' => $g['vehiculo_placa'], 'conductor' => $conductor];
    }

    /** @param array<string, mixed> $datos */
    private function resumen(array $datos, Serie $serie, Sucursal $sucursal, string $motivo, ?Comprobante $referencia): string
    {
        $lineas = [
            "🚚 *GUÍA DE REMISIÓN {$serie->codigo_serie}* (siguiente número)",
            "🏢 {$sucursal->empresa->nombre} · {$sucursal->nombre}",
            "📌 Motivo: {$motivo}",
        ];

        if ($referencia) {
            $lineas[] = "🔗 Ampara: {$referencia->nombreTipo()} {$referencia->numero}";
        }

        if ($datos['destinatario']) {
            $lineas[] = "👤 Destinatario: {$datos['destinatario']['numero_documento']} {$datos['destinatario']['nombre']}";
        }

        $lineas[] = '';
        $lineas[] = "📍 Partida: {$datos['partida']['direccion']} ({$datos['partida']['ubigeo']})";
        $lineas[] = "🏁 Llegada: {$datos['llegada']['direccion']} ({$datos['llegada']['ubigeo']})";
        $lineas[] = '📅 Traslado: '.date('d/m/Y', (int) strtotime($datos['fecha_traslado']));
        $lineas[] = '⚖️ Peso: '.PreparadorComprobante::cantidad((float) $datos['peso_total']).' kg'.($datos['numero_bultos'] ? " · {$datos['numero_bultos']} bultos" : '');

        $lineas[] = match (true) {
            $datos['modalidad'] === '01' => "🚛 Transporte público: {$datos['transportista']['numero_documento']} {$datos['transportista']['nombre']}",
            (bool) ($datos['vehiculo_m1l'] ?? false) => '🚗 Transporte privado en vehículo M1/L',
            default => "🚛 Transporte privado: placa {$datos['vehiculo_placa']} · {$datos['conductor']['nombres']} {$datos['conductor']['apellidos']} (lic. {$datos['conductor']['licencia']})",
        };

        $lineas[] = '';
        $lineas[] = '📦 *Bienes:*';

        foreach ($datos['items'] as $item) {
            $lineas[] = sprintf('• %s %s — %s', PreparadorComprobante::cantidad((float) $item['cantidad']), $item['unidad_medida'], $item['descripcion']);
        }

        return implode("\n", $lineas);
    }
}
