<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }} {{ $comprobante->numero }}</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #222; margin: 0; }
        p { margin: 0; line-height: 1.35; }
        table { width: 100%; border-collapse: collapse; }
        .caja { border: 1px solid #999; border-radius: 4px; padding: 6px 8px; margin-bottom: 8px; }
        .centro { text-align: center; }
        .derecha { text-align: right; }
        .documento { border: 1.5px solid #333; border-radius: 4px; padding: 10px; text-align: center; }
        .documento h2 { font-size: 12px; margin: 3px 0; }
        .items th { background: #f2f2f2; border: 1px solid #999; padding: 4px; font-size: 9px; text-transform: uppercase; }
        .items td { border: 1px solid #ccc; padding: 4px; vertical-align: top; }
        .totales td { padding: 2px 0; }
        .total { font-weight: bold; font-size: 12px; border-top: 1px solid #999; }
        .aviso { border: 2px solid #b91c1c; color: #b91c1c; font-weight: bold; text-align: center; padding: 6px; margin-bottom: 8px; }
        .pie { text-align: center; font-size: 8px; color: #666; border-top: 1px solid #999; padding-top: 6px; }
    </style>
</head>
<body>
    @if($aviso)
        <div class="aviso">{{ $aviso }}</div>
    @endif

    <table style="margin-bottom: 10px;">
        <tr>
            <td style="width: 22%;">
                @if($logo)
                    <img src="{{ $logo }}" alt="Logo" style="max-width: 130px; max-height: 80px;">
                @endif
            </td>
            <td class="centro" style="width: 48%;">
                <p style="font-size: 13px; font-weight: bold;">{{ $empresa->nombre }}</p>
                @if($empresa->razon_social && $empresa->razon_social !== $empresa->nombre)
                    <p>{{ $empresa->razon_social }}</p>
                @endif
                <p>{{ $sucursal->direccion }}</p>
                <p>{{ implode(' - ', array_filter([$sucursal->distrito, $sucursal->provincia, $sucursal->departamento])) }}</p>
                @if($sucursal->telefono || $empresa->telefono)
                    <p>Teléfono: {{ $sucursal->telefono ?: $empresa->telefono }}</p>
                @endif
                @if($empresa->email)
                    <p>{{ $empresa->email }}</p>
                @endif
            </td>
            <td style="width: 30%;">
                <div class="documento">
                    <h2>RUC {{ $empresa->ruc }}</h2>
                    <h2>{{ $titulo }}</h2>
                    <h2>{{ $comprobante->numero }}</h2>
                </div>
            </td>
        </tr>
    </table>

    <div class="caja">
        <table>
            <tr>
                <td style="width: 16%;"><strong>CLIENTE:</strong></td>
                <td style="width: 52%;">{{ $comprobante->cliente_nombre }}</td>
                <td style="width: 16%;"><strong>EMISIÓN:</strong></td>
                <td style="width: 16%;">{{ $comprobante->fecha_emision->format('d/m/Y H:i') }}</td>
            </tr>
            <tr>
                <td><strong>{{ $tipoDocumentoCliente }}:</strong></td>
                <td>{{ $comprobante->cliente_numero_documento }}</td>
                <td><strong>MONEDA:</strong></td>
                <td>{{ $comprobante->moneda }}@if($comprobante->tipo_cambio) (T.C. {{ $comprobante->tipo_cambio }})@endif</td>
            </tr>
            <tr>
                <td><strong>DIRECCIÓN:</strong></td>
                <td>{{ $comprobante->cliente_direccion ?: '-' }}</td>
                <td><strong>FORMA DE PAGO:</strong></td>
                <td>{{ $comprobante->forma_pago === 'credito' ? 'Crédito' : 'Contado'.($comprobante->metodoPago ? ' · '.$comprobante->metodoPago->nombre : '') }}</td>
            </tr>
            @if($datos['orden_compra'])
                <tr><td><strong>O. COMPRA:</strong></td><td colspan="3">{{ $datos['orden_compra'] }}</td></tr>
            @endif
        </table>
    </div>

    <table class="items" style="margin-bottom: 8px;">
        <thead>
            <tr>
                <th style="width: 8%;">Cant.</th>
                <th style="width: 7%;">Und.</th>
                <th style="width: 49%;">Descripción</th>
                <th style="width: 12%;">P. Unit.</th>
                <th style="width: 11%;">Dscto.</th>
                <th style="width: 13%;">Importe</th>
            </tr>
        </thead>
        <tbody>
            @foreach($datos['detalles'] as $detalle)
                <tr>
                    <td class="centro">{{ (float) $detalle['cantidad'] }}</td>
                    <td class="centro">{{ $detalle['unidad_medida'] }}</td>
                    <td>
                        {{ $detalle['descripcion'] }}
                        @if($detalle['gratuito'])
                            <br><em>Transferencia gratuita. Valor referencial: {{ $simbolo }} {{ number_format($detalle['precio_unitario'], 2) }}</em>
                        @endif
                    </td>
                    <td class="derecha">{{ number_format($detalle['gratuito'] ? 0 : $detalle['precio_unitario'], 2) }}</td>
                    <td class="derecha">{{ number_format($detalle['descuento'], 2) }}</td>
                    <td class="derecha">{{ number_format($detalle['total'] - $detalle['icbper'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="caja">
        @foreach($datos['leyendas'] as $leyenda)
            <p><strong>{{ $leyenda['code'] === '1000' ? 'SON: ' : '' }}{{ $leyenda['value'] }}</strong></p>
        @endforeach
    </div>

    @if($datos['detraccion'])
        <div class="caja">
            <p><strong>DETRACCIÓN</strong> · Bien o servicio {{ $datos['detraccion']['codigo'] }} · Cuenta Banco de la Nación {{ $datos['detraccion']['cuenta'] }}</p>
            <p>Porcentaje {{ (float) $datos['detraccion']['porcentaje'] }}% · Monto S/ {{ number_format($datos['detraccion']['monto'], 2) }}</p>
        </div>
    @endif

    @if($comprobante->forma_pago === 'credito')
        <div class="caja">
            <p><strong>PAGO AL CRÉDITO</strong> · Monto neto pendiente: {{ $simbolo }} {{ number_format($datos['monto_neto_pendiente'], 2) }}</p>
            @foreach($datos['cuotas'] as $indice => $cuota)
                <p>Cuota {{ $indice + 1 }}: {{ $simbolo }} {{ number_format($cuota['monto'], 2) }} · vence {{ \Illuminate\Support\Carbon::parse($cuota['fecha'])->format('d/m/Y') }}</p>
            @endforeach
        </div>
    @endif

    @if($datos['observaciones'])
        <div class="caja"><p><strong>OBSERVACIONES:</strong> {{ $datos['observaciones'] }}</p></div>
    @endif

    <table style="margin-bottom: 8px;">
        <tr>
            <td class="centro" style="width: 28%;">
                <img src="{{ $qr }}" alt="QR" style="width: 100px; height: 100px;">
            </td>
            <td style="width: 38%; font-size: 8px; vertical-align: middle;">
                @if($comprobante->hash)
                    <p><strong>Hash:</strong> {{ $comprobante->hash }}</p>
                @endif
                @if($comprobante->user)
                    <p>Atendido por: {{ $comprobante->user->name }}</p>
                @endif
            </td>
            <td style="width: 34%; vertical-align: top;">
                <table class="totales">
                    @foreach([
                        'OP. GRAVADAS' => $comprobante->mto_oper_gravadas,
                        'OP. EXONERADAS' => $comprobante->mto_oper_exoneradas,
                        'OP. INAFECTAS' => $comprobante->mto_oper_inafectas,
                        'OP. GRATUITAS' => $comprobante->mto_oper_gratuitas,
                        'DESCUENTO GLOBAL' => $comprobante->mto_descuento_global,
                        'ICBPER' => $comprobante->mto_icbper,
                    ] as $etiqueta => $importe)
                        @if((float) $importe > 0)
                            <tr><td class="derecha">{{ $etiqueta }}:</td><td class="derecha">{{ number_format((float) $importe, 2) }}</td></tr>
                        @endif
                    @endforeach
                    <tr><td class="derecha">IGV ({{ (float) $datos['porcentaje_igv'] }}%):</td><td class="derecha">{{ number_format((float) $comprobante->mto_igv, 2) }}</td></tr>
                    <tr><td class="derecha total">TOTAL:</td><td class="derecha total">{{ $simbolo }} {{ number_format((float) $comprobante->mto_imp_venta, 2) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="pie">
        <p>Representación impresa de la {{ mb_strtolower($titulo) }}</p>
    </div>
</body>
</html>
