<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }} {{ $comprobante->numero }}</title>
    <style>
        @page { margin: 8px; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 8px; color: #000; margin: 0; }
        p { margin: 0; line-height: 1.3; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .centro { text-align: center; }
        .derecha { text-align: right; }
        .linea { border-top: 1px dashed #000; margin: 4px 0; }
        .aviso { border: 1px solid #000; font-weight: bold; text-align: center; padding: 3px; margin-bottom: 4px; }
    </style>
</head>
<body>
    @if($aviso)
        <div class="aviso">{{ $aviso }}</div>
    @endif

    <div class="centro">
        @if($logo)
            <img src="{{ $logo }}" alt="Logo" style="max-width: 110px; max-height: 60px;">
        @endif
        <p style="font-size: 10px; font-weight: bold;">{{ $empresa->nombre }}</p>
        <p>{{ $empresa->razon_social }}</p>
        <p>RUC {{ $empresa->ruc }}</p>
        <p>{{ $sucursal->direccion }}</p>
        <div class="linea"></div>
        <p style="font-weight: bold;">{{ $titulo }}</p>
        <p style="font-size: 10px; font-weight: bold;">{{ $comprobante->numero }}</p>
    </div>
    <div class="linea"></div>

    <p>Fecha: {{ $comprobante->fecha_emision->format('d/m/Y H:i') }}</p>
    <p>Cliente: {{ $comprobante->cliente_nombre }}</p>
    <p>{{ $tipoDocumentoCliente }}: {{ $comprobante->cliente_numero_documento }}</p>
    @if($comprobante->cliente_direccion)
        <p>Dirección: {{ $comprobante->cliente_direccion }}</p>
    @endif
    <p>Forma de pago: {{ $formaDePago }}</p>
    @if($modifica)
        <p>Modifica a: {{ $modifica }}</p>
        <p>Motivo: {{ $datos['nota']['descripcion'] }}</p>
    @endif
    <div class="linea"></div>

    <table>
        @foreach($datos['detalles'] as $detalle)
            <tr><td colspan="2">{{ $detalle['descripcion'] }}@if($detalle['gratuito']) (GRATUITO)@endif</td></tr>
            <tr>
                <td>{{ (float) $detalle['cantidad'] }} {{ \App\Models\Producto::unidadImpresa($detalle['unidad_medida']) }} x {{ number_format($detalle['precio_unitario'], 2) }}@if($detalle['descuento'] > 0) - dscto. {{ number_format($detalle['descuento'], 2) }}@endif</td>
                <td class="derecha">{{ number_format($detalle['total'] - $detalle['icbper'], 2) }}</td>
            </tr>
        @endforeach
    </table>
    <div class="linea"></div>

    <table>
        @foreach([
            'Op. gravadas' => $comprobante->mto_oper_gravadas,
            'Op. exoneradas' => $comprobante->mto_oper_exoneradas,
            'Op. inafectas' => $comprobante->mto_oper_inafectas,
            'Op. gratuitas' => $comprobante->mto_oper_gratuitas,
            'Descuento global' => $comprobante->mto_descuento_global,
            'ICBPER' => $comprobante->mto_icbper,
        ] as $etiqueta => $importe)
            @if((float) $importe > 0)
                <tr><td>{{ $etiqueta }}</td><td class="derecha">{{ number_format((float) $importe, 2) }}</td></tr>
            @endif
        @endforeach
        <tr><td>IGV ({{ (float) $datos['porcentaje_igv'] }}%)</td><td class="derecha">{{ number_format((float) $comprobante->mto_igv, 2) }}</td></tr>
        <tr><td style="font-size: 10px; font-weight: bold;">TOTAL</td><td class="derecha" style="font-size: 10px; font-weight: bold;">{{ $simbolo }} {{ number_format((float) $comprobante->mto_imp_venta, 2) }}</td></tr>
    </table>
    <p>SON: {{ $enLetras }}</p>
    @foreach($datos['leyendas'] as $leyenda)
        @if($leyenda['code'] !== '1000')
            <p>{{ $leyenda['value'] }}</p>
        @endif
    @endforeach

    @if($datos['detraccion'])
        <div class="linea"></div>
        <p>Detracción {{ (float) $datos['detraccion']['porcentaje'] }}% ({{ $datos['detraccion']['codigo'] }}): S/ {{ number_format($datos['detraccion']['monto'], 2) }}</p>
        <p>Cta. Banco de la Nación: {{ $datos['detraccion']['cuenta'] }}</p>
    @endif

    @if($comprobante->forma_pago === 'credito')
        <div class="linea"></div>
        <p>Neto pendiente: {{ $simbolo }} {{ number_format($datos['monto_neto_pendiente'], 2) }}</p>
        @foreach($datos['cuotas'] as $indice => $cuota)
            <p>Cuota {{ $indice + 1 }}: {{ number_format($cuota['monto'], 2) }} · {{ \Illuminate\Support\Carbon::parse($cuota['fecha'])->format('d/m/Y') }}</p>
        @endforeach
    @endif

    @if($datos['observaciones'])
        <p>Obs.: {{ $datos['observaciones'] }}</p>
    @endif

    <div class="linea"></div>
    <div class="centro">
        <img src="{{ $qr }}" alt="QR" style="width: 90px; height: 90px;">
        @if($comprobante->hash)
            <p style="word-wrap: break-word;">{{ $comprobante->hash }}</p>
        @endif
        <p>Representación impresa de la {{ mb_strtolower($titulo) }}</p>
    </div>
</body>
</html>
