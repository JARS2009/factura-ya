<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Guía de remisión {{ $guia->numero }}</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #222; margin: 0; }
        p { margin: 0; line-height: 1.35; }
        table { width: 100%; border-collapse: collapse; }
        .caja { border: 1px solid #999; border-radius: 4px; padding: 6px 8px; margin-bottom: 8px; }
        .caja h4 { margin: 0 0 3px; font-size: 10px; text-transform: uppercase; }
        .documento { border: 1.5px solid #333; border-radius: 4px; padding: 10px; text-align: center; }
        .documento h2 { font-size: 12px; margin: 3px 0; }
        .items th { background: #f2f2f2; border: 1px solid #999; padding: 4px; font-size: 9px; text-transform: uppercase; }
        .items td { border: 1px solid #ccc; padding: 4px; }
        .centro { text-align: center; }
        .aviso { border: 2px solid #b91c1c; color: #b91c1c; font-weight: bold; text-align: center; padding: 6px; margin-bottom: 8px; }
        .pie { text-align: center; font-size: 8px; color: #666; border-top: 1px solid #999; padding-top: 6px; margin-top: 8px; }
    </style>
</head>
<body>
    @if($aviso)
        <div class="aviso">{{ $aviso }}</div>
    @endif

    <table style="margin-bottom: 10px;">
        <tr>
            <td class="centro" style="width: 65%;">
                <p style="font-size: 13px; font-weight: bold;">{{ $empresa->razon_social ?: $empresa->nombre }}</p>
                <p>{{ $sucursal->direccion }}</p>
            </td>
            <td style="width: 35%;">
                <div class="documento">
                    <h2>RUC {{ $empresa->ruc }}</h2>
                    <h2>GUÍA DE REMISIÓN ELECTRÓNICA REMITENTE</h2>
                    <h2>{{ $guia->numero }}</h2>
                </div>
            </td>
        </tr>
    </table>

    <div class="caja">
        <p><strong>Destinatario:</strong> {{ $datos['destinatario']['nombre'] }} · {{ $datos['destinatario']['numero_documento'] }}</p>
        @if($datos['tercero'])
            <p><strong>{{ $datos['motivo'] === '03' ? 'Comprador' : 'Proveedor' }}:</strong> {{ $datos['tercero']['nombre'] }} · {{ $datos['tercero']['numero_documento'] }}</p>
        @endif
        <p><strong>Emisión:</strong> {{ $guia->fecha_emision->format('d/m/Y H:i') }} · <strong>Inicio del traslado:</strong> {{ $guia->fecha_traslado->format('d/m/Y') }}</p>
        @foreach($datos['documentos_relacionados'] as $documento)
            <p><strong>Documento relacionado:</strong> {{ $documento['descripcion'] }} {{ $documento['numero'] }}</p>
        @endforeach
    </div>

    <div class="caja">
        <h4>Traslado</h4>
        <p><strong>Motivo:</strong> {{ $datos['motivo'] }} · {{ $datos['motivo_nombre'] }}</p>
        <p><strong>Modalidad:</strong> {{ $datos['modalidad'] === '01' ? 'Transporte público' : 'Transporte privado' }}</p>
        <p><strong>Peso bruto:</strong> {{ (float) $datos['peso_total'] }} KGM @if($datos['numero_bultos']) · <strong>Bultos:</strong> {{ $datos['numero_bultos'] }} @endif</p>
        <p><strong>Partida:</strong> {{ $datos['partida']['ubigeo'] }} · {{ $datos['partida']['direccion'] }}</p>
        <p><strong>Llegada:</strong> {{ $datos['llegada']['ubigeo'] }} · {{ $datos['llegada']['direccion'] }}</p>
    </div>

    <div class="caja">
        <h4>Transporte</h4>
        @if($datos['transportista'])
            <p><strong>Transportista:</strong> {{ $datos['transportista']['nombre'] }} · RUC {{ $datos['transportista']['numero_documento'] }} @if($datos['transportista']['numero_mtc']) · MTC {{ $datos['transportista']['numero_mtc'] }} @endif</p>
            <p><strong>Entrega al transportista:</strong> {{ \Illuminate\Support\Carbon::parse($datos['fecha_entrega'])->format('d/m/Y') }}</p>
        @elseif($datos['vehiculo_m1l'])
            <p>Traslado en vehículo de categoría M1 o L.</p>
        @else
            <p><strong>Placa:</strong> {{ $datos['vehiculo_placa'] }}</p>
            <p><strong>Conductor:</strong> {{ $datos['conductor']['nombres'] }} {{ $datos['conductor']['apellidos'] }} · Doc. {{ $datos['conductor']['numero_documento'] }} · Licencia {{ $datos['conductor']['licencia'] }}</p>
        @endif
    </div>

    <table class="items" style="margin-bottom: 8px;">
        <thead>
            <tr><th style="width: 10%;">Cant.</th><th style="width: 10%;">Und.</th><th style="width: 16%;">Código</th><th>Descripción</th></tr>
        </thead>
        <tbody>
            @foreach($datos['items'] as $item)
                <tr>
                    <td class="centro">{{ (float) $item['cantidad'] }}</td>
                    <td class="centro">{{ $item['unidad_medida'] }}</td>
                    <td>{{ $item['codigo'] }}</td>
                    <td>{{ $item['descripcion'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($datos['observaciones'])
        <div class="caja"><p><strong>Observaciones:</strong> {{ $datos['observaciones'] }}</p></div>
    @endif

    @if($qr)
        <div class="centro"><img src="{{ $qr }}" alt="QR" style="width: 110px; height: 110px;"></div>
    @endif

    <div class="pie">
        @if($guia->hash)
            <p>Hash: {{ $guia->hash }}</p>
        @endif
        <p>Representación impresa de la guía de remisión electrónica remitente</p>
    </div>
</body>
</html>
