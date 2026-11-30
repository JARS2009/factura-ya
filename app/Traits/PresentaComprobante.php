<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\Comprobante;
use App\Models\ConfiguracionEmpresa;
use Illuminate\Http\Request;

/** Resumen de un comprobante para las pantallas de emisión (resultado y pendientes). */
trait PresentaComprobante
{
    /** @return array<string, mixed>|null */
    private function resultadoDeLaSesion(Request $request, int $sucursalId): ?array
    {
        $comprobante = $request->session()->has('comprobante_emitido')
            ? Comprobante::query()
                ->where('sucursal_id', $sucursalId)
                ->whereKey($request->session()->get('comprobante_emitido'))
                ->first()
            : null;

        return $comprobante ? $this->presentar($comprobante) : null;
    }

    /** @return array<string, mixed> */
    private function presentar(Comprobante $comprobante): array
    {
        $base = "/facturacion/comprobantes/{$comprobante->id}";
        $ruta = $comprobante->metodo_emision === ConfiguracionEmpresa::METODO_PSE ? 'pse' : 'certificado';
        $porPse = $comprobante->metodo_emision === ConfiguracionEmpresa::METODO_PSE && $comprobante->facturalo_documento_id;
        $aceptado = $comprobante->estado === Comprobante::ESTADO_ACEPTADO;

        return [
            'id' => $comprobante->id,
            'numero' => $comprobante->numero,
            'tipo_documento' => $comprobante->tipo_documento,
            'cliente' => $comprobante->cliente_nombre,
            'moneda' => $comprobante->moneda,
            'total' => $comprobante->mto_imp_venta,
            'estado' => $comprobante->estado,
            'entorno' => $comprobante->entorno,
            'metodo' => $comprobante->metodo_emision,
            'codigo' => $comprobante->sunat_codigo,
            'mensaje' => $comprobante->sunat_mensaje,
            'notas' => $comprobante->sunat_notas ?? [],
            'pdf_url' => "{$base}/pdf",
            'ticket_url' => "{$base}/pdf?formato=ticket",
            'xml_url' => $comprobante->xml_path || ($porPse && $aceptado) ? "{$base}/xml" : null,
            'cdr_url' => $comprobante->cdr_path || ($porPse && $aceptado) ? "{$base}/cdr" : null,
            'reintentar_url' => $comprobante->estado === Comprobante::ESTADO_PENDIENTE
                ? "/facturacion/{$ruta}/comprobantes/{$comprobante->id}/reintentar"
                : null,
        ];
    }
}
