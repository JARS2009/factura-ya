<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\Comprobante;
use App\Models\Serie;
use App\Models\User;
use App\Models\WhatsappSolicitud;
use App\Services\Context\ContextService;
use App\Services\Facturacion\NotaService;
use Illuminate\Support\Str;

/**
 * Nota de crédito o débito pedida por WhatsApp sobre una boleta o factura que el usuario puede
 * ver. El comprobante sale de lo que dijo o de la conversación («esa factura»); el motivo, del
 * catálogo de SUNAT. Queda esperando su confirmación.
 */
class PreparadorNota
{
    public function __construct(
        private readonly NotaService $notas,
        private readonly ContextService $contexto,
    ) {}

    /**
     * @param  array{tipo_documento: string, documento_referencia: string, motivo_codigo: string, motivo_descripcion: string, items: list<array{descripcion: string, cantidad: float, precio_unitario: float, es_servicio: bool, unidad_medida: string}>, observaciones: string}  $pedido
     * @return WhatsappSolicitud|string La solicitud creada, o lo que falta para crearla.
     */
    public function preparar(User $user, array $pedido): WhatsappSolicitud|string
    {
        $esCredito = $pedido['tipo_documento'] === 'nota_credito';
        $tipoNota = $esCredito ? Comprobante::TIPO_NOTA_CREDITO : Comprobante::TIPO_NOTA_DEBITO;
        $nombreNota = $esCredito ? 'nota de crédito' : 'nota de débito';
        $afectado = $this->afectado($user, $pedido['documento_referencia']);

        if (! $afectado) {
            return $pedido['documento_referencia'] === ''
                ? "¿A qué factura o boleta le emito la {$nombreNota}? Dime su serie y número, por ejemplo *F001-3*."
                : "No encontré el comprobante *{$pedido['documento_referencia']}* en tus sucursales. Revisa la serie y el número.";
        }

        if ($impedimento = $this->notas->impedimento($afectado)) {
            return "No se puede emitir una {$nombreNota} para *{$afectado->numero}*: {$impedimento}";
        }

        // El ajuste de cuotas pide el nuevo cronograma: solo desde el sistema.
        $motivos = array_filter(
            $this->notas->motivos($tipoNota, $afectado),
            static fn (int|string $codigo): bool => str_pad((string) $codigo, 2, '0', STR_PAD_LEFT) !== NotaService::MOTIVO_CUOTAS,
            ARRAY_FILTER_USE_KEY,
        );
        $motivo = $pedido['motivo_codigo'] !== '00' ? $pedido['motivo_codigo'] : ($esCredito ? '01' : '02');

        if (! isset($motivos[$motivo])) {
            return "Ese motivo no aplica a *{$afectado->numero}* por WhatsApp. Elige uno:\n"
                .collect($motivos)->map(fn (string $nombre, int|string $codigo): string => '• '.str_pad((string) $codigo, 2, '0', STR_PAD_LEFT)." — {$nombre}")->implode("\n");
        }

        $total = $esCredito && in_array($motivo, NotaService::MOTIVOS_TOTALES, true);
        $items = [];

        if (! $total) {
            if ($pedido['items'] === []) {
                return "¿Qué conceptos y montos lleva la {$nombreNota}? Por ejemplo: _descuento de 20 soles_.";
            }

            foreach ($pedido['items'] as $item) {
                if ($item['cantidad'] <= 0 || $item['precio_unitario'] <= 0) {
                    return "¿Cuál es el monto de *{$item['descripcion']}*? Dímelo con IGV incluido.";
                }

                $items[] = [
                    'descripcion' => $item['descripcion'],
                    'unidad_medida' => $item['unidad_medida'],
                    'cantidad' => $item['cantidad'],
                    'precio_unitario' => $item['precio_unitario'],
                    'tipo_afectacion_igv' => '10',
                ];
            }
        }

        $importe = $total
            ? (float) $afectado->mto_imp_venta
            : round(array_sum(array_map(static fn (array $i): float => round($i['cantidad'] * $i['precio_unitario'], 2), $items)), 2);

        if ($esCredito && $importe > $this->notas->disponible($afectado) + 0.001) {
            return sprintf('La nota sumaría S/ %.2f y de %s solo quedan S/ %.2f por acreditar.', $importe, $afectado->numero, $this->notas->disponible($afectado));
        }

        $letra = $afectado->serie[0];
        $serie = Serie::query()
            ->where('sucursal_id', $afectado->sucursal_id)
            ->where('tipo_documento', $esCredito ? Serie::TIPO_NOTA_CREDITO : Serie::TIPO_NOTA_DEBITO)
            ->where('estado', 'activo')
            ->where('codigo_serie', 'like', "{$letra}%")
            ->orderBy('codigo_serie')
            ->first();

        if (! $serie) {
            return "La sucursal no tiene una serie activa de {$nombreNota} que empiece con *{$letra}* (por ejemplo {$letra}C01).";
        }

        $datos = [
            'clave_emision' => (string) Str::uuid(),
            'tipo_documento' => $tipoNota,
            'comprobante_id' => $afectado->id,
            'serie_id' => $serie->id,
            'motivo_codigo' => $motivo,
            'motivo_descripcion' => $pedido['motivo_descripcion'] !== '' ? mb_strtoupper($pedido['motivo_descripcion']) : mb_strtoupper($motivos[$motivo]),
            'items' => $items,
            'cuotas' => [],
            'observaciones' => $pedido['observaciones'] !== '' ? $pedido['observaciones'] : null,
        ];

        return WhatsappSolicitud::query()->create([
            'user_id' => $user->id,
            'sucursal_id' => $afectado->sucursal_id,
            'tipo' => WhatsappSolicitud::TIPO_NOTA,
            'estado' => WhatsappSolicitud::ESTADO_PENDIENTE,
            'datos' => $datos,
            'resumen' => $this->resumen($datos, $afectado, $serie, $motivos[$motivo], $importe, $total),
            'expira_at' => now()->addMinutes(WhatsappSolicitud::MINUTOS_VIGENCIA),
        ]);
    }

    /** La boleta o factura «F001-3», solo en sucursales a las que el usuario tiene acceso. */
    private function afectado(User $user, string $referencia): ?Comprobante
    {
        if (! preg_match('/^([A-Z0-9]{4})-(\d{1,8})$/', $referencia, $partes)) {
            return null;
        }

        return Comprobante::query()
            ->whereIn('sucursal_id', $this->sucursalesDe($user))
            ->whereIn('tipo_documento', [Comprobante::TIPO_FACTURA, Comprobante::TIPO_BOLETA])
            ->where('serie', $partes[1])
            ->where('correlativo', (int) $partes[2])
            ->latest('id')
            ->first();
    }

    /** @return list<int> */
    private function sucursalesDe(User $user): array
    {
        $ids = [];

        foreach ($this->contexto->getEmpresasDisponibles($user) as $empresa) {
            foreach ($this->contexto->getSucursalesDisponibles($user, $empresa->id) as $sucursal) {
                $ids[] = $sucursal->id;
            }
        }

        return $ids;
    }

    /** @param array<string, mixed> $datos */
    private function resumen(array $datos, Comprobante $afectado, Serie $serie, string $motivo, float $importe, bool $total): string
    {
        $esCredito = $datos['tipo_documento'] === Comprobante::TIPO_NOTA_CREDITO;
        $lineas = [
            '📄 *'.($esCredito ? 'NOTA DE CRÉDITO' : 'NOTA DE DÉBITO')." {$serie->codigo_serie}* (siguiente número)",
            "🔗 Modifica: *{$afectado->nombreTipo()} {$afectado->numero}* (S/ ".number_format((float) $afectado->mto_imp_venta, 2).')',
            "👤 {$afectado->cliente_numero_documento} {$afectado->cliente_nombre}",
            "📌 Motivo: {$datos['motivo_codigo']} — {$motivo}",
        ];

        if ($datos['motivo_descripcion'] !== mb_strtoupper($motivo)) {
            $lineas[] = "📝 {$datos['motivo_descripcion']}";
        }

        $lineas[] = '';

        if ($total) {
            $lineas[] = '🧾 Se devuelve el comprobante completo.';
        } else {
            $lineas[] = '🧾 *Detalle:*';

            foreach ($datos['items'] as $item) {
                $lineas[] = sprintf('• %s × %s — S/ %s', PreparadorComprobante::cantidad($item['cantidad']), $item['descripcion'], number_format(round($item['cantidad'] * $item['precio_unitario'], 2), 2));
            }
        }

        $lineas[] = sprintf('*TOTAL: S/ %s*', number_format($importe, 2));

        return implode("\n", $lineas);
    }
}
