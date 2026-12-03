<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\DTOs\WhatsApp\MensajeEntrante;
use App\Models\Producto;
use App\Services\IA\ClienteIa;
use App\Services\IA\SinClavesDisponiblesException;

/**
 * Entiende con IA lo que el usuario pide por WhatsApp (texto o nota de voz), con el contexto de
 * la conversación y de sus últimos documentos. Solo interpreta: series, clientes, importes y
 * direcciones los valida y completa el sistema antes de mostrarlos para confirmar.
 *
 * @phpstan-type Item array{descripcion: string, cantidad: float, precio_unitario: float, es_servicio: bool, unidad_medida: string}
 * @phpstan-type Guia array{motivo_traslado: string, descripcion_motivo: string, modalidad: string, fecha_traslado: string, peso_total_kg: float, numero_bultos: int, llegada_direccion: string, llegada_ubigeo: string, vehiculo_m1l: bool, vehiculo_placa: string, conductor_documento: string, conductor_licencia: string, transportista_ruc: string}
 * @phpstan-type Pedido array{accion: string, tipo_documento: string, cliente_documento: string, documento_referencia: string, motivo_codigo: string, motivo_descripcion: string, items: list<Item>, guia: Guia, observaciones: string, respuesta: string, transcripcion: string}
 */
class InterpreteMensaje
{
    public const ACCION_EMITIR = 'emitir';

    public const ACCION_CONFIRMAR = 'confirmar';

    public const ACCION_CANCELAR = 'cancelar';

    public const ACCION_OTRO = 'otro';

    public const TIPOS = ['factura', 'boleta', 'nota_credito', 'nota_debito', 'guia'];

    public function __construct(private readonly ClienteIa $ia) {}

    /**
     * @param  string|null  $pendiente  Resumen de lo que espera confirmación, si lo hay.
     * @return Pedido
     *
     * @throws SinClavesDisponiblesException
     */
    public function interpretar(MensajeEntrante $mensaje, ?string $pendiente = null, string $historial = '', string $documentos = '(ninguno)'): array
    {
        $usuario = implode("\n\n", array_filter([
            "Conversación reciente (lo último está al final):\n".($historial !== '' ? $historial : '(sin mensajes previos)'),
            "Últimos documentos emitidos por el usuario (el primero es el más reciente):\n{$documentos}",
            $pendiente !== null ? "Documento que espera su confirmación:\n{$pendiente}" : null,
            $mensaje->esAudio()
                ? 'Mensaje nuevo: el usuario envió la nota de voz adjunta. Transcríbela e interpreta lo que pide.'
                : "Mensaje nuevo del usuario:\n\"\"\"\n{$mensaje->texto}\n\"\"\"",
        ]));

        $datos = $this->ia->json($this->instrucciones(), $usuario, $this->esquema(), $mensaje->audio)['datos'];

        return $this->normalizar($datos);
    }

    private function instrucciones(): string
    {
        $hoy = now()->format('Y-m-d (l)');
        $notasCredito = $this->catalogo((array) config('facturacion.notas.07'));
        $notasDebito = $this->catalogo((array) config('facturacion.notas.08'));
        $motivosGuia = $this->catalogo((array) config('facturacion.guias.motivos'));

        return <<<TXT
        Eres el asistente de FactuNext, un sistema de facturación electrónica de Perú (SUNAT).
        El usuario te escribe por WhatsApp para emitir documentos. Hoy es {$hoy}.
        Interpreta el MENSAJE NUEVO usando la conversación como contexto: si completa o corrige un pedido
        anterior (por ejemplo, te da el peso o la placa que le pediste), devuelve el pedido COMPLETO,
        juntando lo que ya dijo antes con lo nuevo.

        "accion":
        - "emitir": pide emitir (crear, hacer, sacar, generar) un documento, o completa los datos de uno.
        - "confirmar": acepta el documento pendiente (sí, confirmo, dale, emítela, correcto).
        - "cancelar": rechaza el documento pendiente (no, cancela, está mal, olvídalo).
        - "otro": saludo, pregunta o algo que no es emitir. Responde breve en "respuesta".

        "tipo_documento": factura | boleta | nota_credito | nota_debito | guia.
        - factura si menciona factura o un RUC; boleta si menciona boleta, DNI o no identifica al cliente.

        "documento_referencia": serie-número del documento al que se refiere ("F001-3"), tomado de lo que diga
        o de la conversación y la lista de últimos documentos ("esa factura", "la última boleta" = la más
        reciente de ese tipo). Obligatorio en notas; en guías, la factura o boleta que ampara el traslado si
        la menciona. Vacío si no aplica. Nunca inventes un número que no esté en el contexto.

        Notas de crédito: "motivo_codigo" de este catálogo (si no dice el motivo usa "01"):
        {$notasCredito}
        Notas de débito: "motivo_codigo" de este catálogo (si no dice el motivo usa "02"):
        {$notasDebito}
        "motivo_descripcion": el motivo en sus palabras, breve.
        En notas de crédito 01, 02 y 06 no hacen falta ítems (se devuelve todo el comprobante).

        "cliente_documento": solo dígitos del RUC (11) o DNI (8) del cliente o destinatario. Los números
        dictados pueden venir en grupos ("diez setenta y seis..." = "1076..."). Vacío si no lo dijo.

        "items": cada producto o servicio con descripción en MAYÚSCULAS, cantidad (1 si no la dice),
        precio_unitario con IGV incluido (si da un total por varias unidades, divídelo; 0 si no lo dice;
        en guías siempre 0), es_servicio (asesoría, mantenimiento, transporte, alquiler...), y
        unidad_medida: NIU (unidad), KGM (kilos), LTR (litros), MTR (metros), BX (cajas), PK (paquetes),
        GLL (galones), DZN (docenas) o ZZ (servicio).
        Corrige palabras mal transcritas por contexto ("UCB" o "yu es bi" es "USB").

        "guia" (solo para guías de remisión; deja vacío lo que no dijo, nunca inventes):
        - motivo_traslado del catálogo (si es una venta o no lo dice, "01"):
        {$motivosGuia}
        - descripcion_motivo: solo con el motivo 13 (otros).
        - modalidad: "privado" (con su propio vehículo) o "publico" (contrata una empresa de transporte).
        - fecha_traslado: AAAA-MM-DD ("hoy", "mañana" → calcúlala). Vacío si no la dice.
        - peso_total_kg: peso bruto total en kilos (0 si no lo dice). numero_bultos (0 si no lo dice).
        - llegada_direccion y llegada_ubigeo (6 dígitos del INEI, solo si estás seguro del distrito): solo
          si da una dirección de llegada distinta a la dirección fiscal del destinatario.
        - vehiculo_m1l: true si dice que va en un vehículo pequeño de categoría M1 o L (auto, moto, mototaxi).
        - vehiculo_placa, conductor_documento (DNI), conductor_licencia: para transporte privado.
        - transportista_ruc: para transporte público.

        "observaciones": solo si pide una nota u observación en el documento.
        "transcripcion": lo que entendiste del mensaje nuevo (la transcripción si es audio).
        Responde siempre en español y solo con el JSON pedido.
        TXT;
    }

    /** @param array<int|string, string> $catalogo */
    private function catalogo(array $catalogo): string
    {
        return collect($catalogo)
            ->map(fn (string $nombre, int|string $codigo): string => '  '.str_pad((string) $codigo, 2, '0', STR_PAD_LEFT)." = {$nombre}")
            ->implode("\n");
    }

    /** @return array<string, mixed> */
    private function esquema(): array
    {
        $texto = ['type' => 'string'];

        return [
            'type' => 'object',
            'properties' => [
                'accion' => ['type' => 'string', 'enum' => [self::ACCION_EMITIR, self::ACCION_CONFIRMAR, self::ACCION_CANCELAR, self::ACCION_OTRO]],
                'tipo_documento' => ['type' => 'string', 'enum' => [...self::TIPOS, 'ninguno']],
                'cliente_documento' => $texto,
                'documento_referencia' => $texto,
                'motivo_codigo' => $texto,
                'motivo_descripcion' => $texto,
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'descripcion' => $texto,
                            'cantidad' => ['type' => 'number'],
                            'precio_unitario' => ['type' => 'number'],
                            'es_servicio' => ['type' => 'boolean'],
                            'unidad_medida' => $texto,
                        ],
                        'required' => ['descripcion', 'cantidad', 'precio_unitario', 'es_servicio', 'unidad_medida'],
                    ],
                ],
                'guia' => [
                    'type' => 'object',
                    'properties' => [
                        'motivo_traslado' => $texto,
                        'descripcion_motivo' => $texto,
                        'modalidad' => $texto,
                        'fecha_traslado' => $texto,
                        'peso_total_kg' => ['type' => 'number'],
                        'numero_bultos' => ['type' => 'integer'],
                        'llegada_direccion' => $texto,
                        'llegada_ubigeo' => $texto,
                        'vehiculo_m1l' => ['type' => 'boolean'],
                        'vehiculo_placa' => $texto,
                        'conductor_documento' => $texto,
                        'conductor_licencia' => $texto,
                        'transportista_ruc' => $texto,
                    ],
                ],
                'observaciones' => $texto,
                'respuesta' => $texto,
                'transcripcion' => $texto,
            ],
            'required' => ['accion', 'tipo_documento', 'cliente_documento', 'documento_referencia', 'motivo_codigo', 'motivo_descripcion', 'items', 'observaciones', 'respuesta', 'transcripcion'],
        ];
    }

    /**
     * La IA puede devolver tipos o valores inesperados: se dejan en una forma segura.
     *
     * @param  array<mixed>  $datos
     * @return Pedido
     */
    private function normalizar(array $datos): array
    {
        $accion = (string) ($datos['accion'] ?? self::ACCION_OTRO);
        $texto = static fn (mixed $valor, int $largo = 250): string => mb_substr(trim(is_scalar($valor) ? (string) $valor : ''), 0, $largo);
        $digitos = static fn (mixed $valor): string => preg_replace('/\D/', '', is_scalar($valor) ? (string) $valor : '') ?? '';
        $items = [];

        foreach ((array) ($datos['items'] ?? []) as $item) {
            if (! is_array($item) || $texto($item['descripcion'] ?? '') === '') {
                continue;
            }

            $esServicio = (bool) ($item['es_servicio'] ?? false);
            $unidad = mb_strtoupper($texto($item['unidad_medida'] ?? ''));

            $items[] = [
                'descripcion' => mb_strtoupper($texto($item['descripcion'])),
                'cantidad' => round(max(0.0, (float) ($item['cantidad'] ?? 1)), 3),
                'precio_unitario' => round(max(0.0, (float) ($item['precio_unitario'] ?? 0)), 2),
                'es_servicio' => $esServicio,
                'unidad_medida' => $esServicio ? 'ZZ' : (in_array($unidad, Producto::UNIDADES_MEDIDA, true) && ! in_array($unidad, Producto::UNIDADES_SERVICIO, true) ? $unidad : 'NIU'),
            ];
        }

        $guia = (array) ($datos['guia'] ?? []);
        $fecha = $texto($guia['fecha_traslado'] ?? '', 10);
        $modalidad = mb_strtolower($texto($guia['modalidad'] ?? ''));
        $referencia = mb_strtoupper(preg_replace('/\s+/', '', $texto($datos['documento_referencia'] ?? '', 20)) ?? '');

        return [
            'accion' => in_array($accion, [self::ACCION_EMITIR, self::ACCION_CONFIRMAR, self::ACCION_CANCELAR], true) ? $accion : self::ACCION_OTRO,
            'tipo_documento' => in_array($datos['tipo_documento'] ?? null, self::TIPOS, true) ? (string) $datos['tipo_documento'] : 'boleta',
            'cliente_documento' => $digitos($datos['cliente_documento'] ?? ''),
            'documento_referencia' => preg_match('/^[A-Z0-9]{4}-\d{1,8}$/', $referencia) ? $referencia : '',
            'motivo_codigo' => str_pad($digitos($datos['motivo_codigo'] ?? ''), 2, '0', STR_PAD_LEFT),
            'motivo_descripcion' => $texto($datos['motivo_descripcion'] ?? '', 200),
            'items' => $items,
            'guia' => [
                'motivo_traslado' => str_pad($digitos($guia['motivo_traslado'] ?? '') ?: '01', 2, '0', STR_PAD_LEFT),
                'descripcion_motivo' => $texto($guia['descripcion_motivo'] ?? '', 100),
                'modalidad' => in_array($modalidad, ['privado', 'publico'], true) ? $modalidad : '',
                'fecha_traslado' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : '',
                'peso_total_kg' => round(max(0.0, (float) ($guia['peso_total_kg'] ?? 0)), 3),
                'numero_bultos' => max(0, (int) ($guia['numero_bultos'] ?? 0)),
                'llegada_direccion' => mb_strtoupper($texto($guia['llegada_direccion'] ?? '', 150)),
                'llegada_ubigeo' => $digitos($guia['llegada_ubigeo'] ?? ''),
                'vehiculo_m1l' => (bool) ($guia['vehiculo_m1l'] ?? false),
                'vehiculo_placa' => mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $texto($guia['vehiculo_placa'] ?? '', 20)) ?? ''),
                'conductor_documento' => $digitos($guia['conductor_documento'] ?? ''),
                'conductor_licencia' => mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $texto($guia['conductor_licencia'] ?? '', 20)) ?? ''),
                'transportista_ruc' => $digitos($guia['transportista_ruc'] ?? ''),
            ],
            'observaciones' => $texto($datos['observaciones'] ?? ''),
            'respuesta' => $texto($datos['respuesta'] ?? '', 1500),
            'transcripcion' => $texto($datos['transcripcion'] ?? '', 1500),
        ];
    }
}
