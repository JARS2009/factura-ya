<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }} {{ $comprobante->numero }}</title>
    <style>
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 10px;
            margin: 0;
            padding: 0;
            color: #333;
        }
        p { margin: 0; line-height: 1.35; }
        .aviso {
            border: 1.5px solid #b91c1c;
            background: #fef2f2;
            color: #b91c1c;
            font-weight: bold;
            text-align: center;
            padding: 6px;
            margin-bottom: 10px;
            border-radius: 4px;
            font-size: 10px;
        }
        .header {
            width: 100%;
            border-bottom: 1px solid #999;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .header-table { width: 100%; border-collapse: collapse; }
        .logo-cell { width: 24%; text-align: center; vertical-align: middle; }
        .logo-cell img { max-width: 135px; max-height: 85px; }
        .company-cell { width: 46%; text-align: center; vertical-align: middle; padding: 0 8px; }
        .company-cell h2 { font-size: 13px; margin: 0 0 3px 0; color: #111; }
        .doc-cell { width: 30%; vertical-align: middle; }
        .document-info {
            border: 1.5px solid #333;
            padding: 8px;
            text-align: center;
            border-radius: 4px;
        }
        .document-info h2 { font-size: 11.5px; margin: 3px 0; color: #111; }

        .client-info {
            width: 100%;
            margin-bottom: 10px;
            border: 1px solid #999;
            border-radius: 4px;
            padding: 4px 6px;
            box-sizing: border-box;
        }
        .client-info table { width: 100%; border-collapse: collapse; }
        .client-info td { padding: 2px 4px; vertical-align: top; }

        .items-table {
            width: 100%;
            border: 1px solid #999;
            border-radius: 4px;
            border-collapse: separate;
            border-spacing: 0;
            margin-bottom: 10px;
            table-layout: fixed;
        }
        .items-table th {
            background-color: #f5f5f5;
            border-bottom: 1px solid #999;
            border-right: 1px solid #ccc;
            padding: 5px 4px;
            font-size: 9px;
            text-transform: uppercase;
            text-align: center;
        }
        .items-table th:last-child, .items-table td:last-child { border-right: none; }
        .items-table td {
            padding: 5px 4px;
            border-right: 1px solid #ddd;
            vertical-align: top;
        }
        .centro { text-align: center; }
        .derecha { text-align: right; }

        .legend-container {
            border: 1px solid #999;
            border-radius: 4px;
            padding: 5px 10px;
            margin-bottom: 8px;
        }
        .bottom-table {
            width: 100%;
            border: 1px solid #999;
            border-radius: 4px;
            margin-bottom: 8px;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .bottom-table > tbody > tr > td {
            padding: 8px;
            vertical-align: top;
        }
        .totals-table { width: 100%; border-collapse: collapse; }
        .totals-table td { padding: 2.5px 0; }
        .totals-table .total-row td {
            font-weight: bold;
            font-size: 11.5px;
            border-top: 1px solid #999;
            padding-top: 4px;
        }
        .hash-info {
            padding: 4px 10px;
            font-size: 8px;
            color: #555;
            text-align: center;
            border: 1px dashed #ccc;
            border-radius: 3px;
            margin-bottom: 8px;
            word-break: break-all;
        }
        .footer {
            width: 100%;
            border-top: 1px solid #999;
            padding-top: 6px;
            text-align: center;
            font-size: 8.5px;
            color: #666;
        }
    </style>
</head>
<body>
    @if($aviso)
        <div class="aviso">{{ $aviso }}</div>
    @endif

    <div class="header">
        <table class="header-table">
            <tr>
                <td class="logo-cell">
                    @if($logo)
                        <img src="{{ $logo }}" alt="Logo">
                    @endif
                </td>
                <td class="company-cell">
                    <h2>{{ $empresa->nombre }}</h2>
                    @if($empresa->razon_social && $empresa->razon_social !== $empresa->nombre)
                        <p style="font-size: 9px; text-transform: uppercase;">{{ $empresa->razon_social }}</p>
                    @endif
                    <p>{{ $sucursal->direccion }}</p>
                    @php
                        $ubigeoTexto = implode(' - ', array_filter([$sucursal->distrito, $sucursal->provincia, $sucursal->departamento]));
                    @endphp
                    @if($ubigeoTexto)
                        <p>{{ $ubigeoTexto }}</p>
                    @endif
                    @if($sucursal->telefono || $empresa->telefono)
                        <p><strong>Teléfono:</strong> {{ $sucursal->telefono ?: $empresa->telefono }}</p>
                    @endif
                    @if($empresa->email)
                        <p><strong>Correo:</strong> {{ $empresa->email }}</p>
                    @endif
                </td>
                <td class="doc-cell">
                    <div class="document-info">
                        <h2>RUC: {{ $empresa->ruc }}</h2>
                        <h2>{{ $titulo }}</h2>
                        <h2>{{ $comprobante->numero }}</h2>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="client-info">
        <table>
            <tr>
                <td style="width: 15%;"><strong>CLIENTE:</strong></td>
                <td style="width: 51%; text-transform: uppercase;">{{ $comprobante->cliente_nombre }}</td>
                <td style="width: 17%;"><strong>FECHA EMISIÓN:</strong></td>
                <td style="width: 17%;">{{ $comprobante->fecha_emision->format('d/m/Y H:i') }}</td>
            </tr>
            <tr>
                <td><strong>{{ $tipoDocumentoCliente }}:</strong></td>
                <td>{{ $comprobante->cliente_numero_documento }}</td>
                <td><strong>MONEDA:</strong></td>
                <td>{{ $comprobante->moneda }}@if($comprobante->tipo_cambio) (T.C. {{ $comprobante->tipo_cambio }})@endif</td>
            </tr>
            <tr>
                <td><strong>DIRECCIÓN:</strong></td>
                <td style="text-transform: uppercase;">{{ $comprobante->cliente_direccion ?: '-' }}</td>
                <td><strong>FORMA PAGO:</strong></td>
                <td>{{ $formaDePago }}</td>
            </tr>
            @if($modifica)
                <tr>
                    <td><strong>MODIFICA A:</strong></td>
                    <td>{{ $modifica }}</td>
                    <td><strong>MOTIVO:</strong></td>
                    <td>{{ $datos['nota']['codigo_motivo'] }} · {{ $datos['nota']['descripcion'] }}</td>
                </tr>
            @endif
            @if(!empty($datos['orden_compra']))
                <tr>
                    <td><strong>O. COMPRA:</strong></td>
                    <td colspan="3">{{ $datos['orden_compra'] }}</td>
                </tr>
            @endif
        </table>
    </div>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 8%;">Cant.</th>
                <th style="width: 8%;">Und.</th>
                <th style="width: 48%;">Descripción</th>
                <th style="width: 12%;">P. Unit.</th>
                <th style="width: 11%;">Dscto.</th>
                <th style="width: 13%;">Importe</th>
            </tr>
        </thead>
        <tbody>
            @foreach($datos['detalles'] as $detalle)
                <tr>
                    <td class="centro">{{ (float) $detalle['cantidad'] }}</td>
                    <td class="centro">{{ \App\Models\Producto::unidadImpresa($detalle['unidad_medida']) }}</td>
                    <td style="text-transform: uppercase;">
                        {{ $detalle['descripcion'] }}
                        @if($detalle['gratuito'])
                            <br><em style="font-size: 8.5px; color: #555;">Transferencia gratuita. Valor referencial: {{ $simbolo }} {{ number_format($detalle['precio_unitario'], 2) }}</em>
                        @endif
                    </td>
                    <td class="derecha">{{ number_format($detalle['gratuito'] ? 0 : $detalle['precio_unitario'], 2) }}</td>
                    <td class="derecha">{{ number_format($detalle['descuento'], 2) }}</td>
                    <td class="derecha">{{ number_format($detalle['total'] - $detalle['icbper'], 2) }}</td>
                </tr>
            @endforeach

            @php $faltantes = max(0, 8 - count($datos['detalles'])); @endphp
            @for($i = 0; $i < $faltantes; $i++)
                <tr>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
            @endfor
        </tbody>
    </table>

    <div class="legend-container">
        @foreach($datos['leyendas'] as $leyenda)
            <p><strong>{{ $leyenda['code'] === '1000' ? 'SON: ' : '' }}{{ $leyenda['value'] }}</strong></p>
        @endforeach
    </div>

    @if(!empty($datos['detraccion']))
        <div class="legend-container">
            <p><strong>DETRACCIÓN</strong> · Bien o servicio {{ $datos['detraccion']['codigo'] }} · Cuenta Banco de la Nación {{ $datos['detraccion']['cuenta'] }}</p>
            <p>Porcentaje {{ (float) $datos['detraccion']['porcentaje'] }}% · Monto S/ {{ number_format($datos['detraccion']['monto'], 2) }}</p>
        </div>
    @endif

    @if($comprobante->forma_pago === 'credito')
        <div class="legend-container">
            <p><strong>PAGO AL CRÉDITO</strong> · Monto neto pendiente: {{ $simbolo }} {{ number_format($datos['monto_neto_pendiente'], 2) }}</p>
            @foreach($datos['cuotas'] as $indice => $cuota)
                <p>Cuota {{ $indice + 1 }}: {{ $simbolo }} {{ number_format($cuota['monto'], 2) }} · vence {{ \Illuminate\Support\Carbon::parse($cuota['fecha'])->format('d/m/Y') }}</p>
            @endforeach
        </div>
    @endif

    @if(!empty($datos['observaciones']))
        <div class="legend-container">
            <p><strong>OBSERVACIONES:</strong> {{ $datos['observaciones'] }}</p>
        </div>
    @endif

    <table class="bottom-table">
        <tr>
            <td style="width: 32%; text-align: center; vertical-align: middle;">
                <p style="font-size: 9px;">{{ ucfirst(mb_strtolower($titulo, 'UTF-8')) }} generada</p>
                <p style="font-size: 9px;">el {{ $comprobante->fecha_emision->format('d/m/Y') }}</p>
                @if($comprobante->user)
                    <p style="margin-top: 6px; font-size: 8px; color: #555;">Atendido por: {{ $comprobante->user->name }}</p>
                @endif
                <p style="margin-top: 6px; font-size: 7.5px; color: #888;">Impreso el {{ now()->format('d/m/Y H:i:s') }}</p>
            </td>
            <td style="width: 30%; text-align: center; vertical-align: middle;">
                <img src="{{ $qr }}" alt="QR" style="width: 96px; height: 96px;">
            </td>
            <td style="width: 38%; vertical-align: top;">
                <table class="totals-table">
                    @foreach([
                        'OP. GRAVADAS' => $comprobante->mto_oper_gravadas,
                        'OP. EXONERADAS' => $comprobante->mto_oper_exoneradas,
                        'OP. INAFECTAS' => $comprobante->mto_oper_inafectas,
                        'OP. GRATUITAS' => $comprobante->mto_oper_gratuitas,
                        'DESCUENTO GLOBAL' => $comprobante->mto_descuento_global,
                        'IGV' => $comprobante->mto_igv,
                        'ICBPER' => $comprobante->mto_icbper,
                    ] as $etiqueta => $monto)
                        @if((float) $monto > 0)
                            <tr>
                                <td>{{ $etiqueta }}:</td>
                                <td class="derecha">{{ $simbolo }} {{ number_format((float) $monto, 2) }}</td>
                            </tr>
                        @endif
                    @endforeach
                    <tr class="total-row">
                        <td>IMPORTE TOTAL:</td>
                        <td class="derecha">{{ $simbolo }} {{ number_format((float) $comprobante->mto_imp_venta, 2) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    @if(!empty($hash))
        <div class="hash-info">
            <strong>Resumen (Hash):</strong> {{ $hash }}
        </div>
    @endif

    <div class="footer">
        <p>Representación impresa de la {{ mb_strtolower($titulo, 'UTF-8') }}.</p>
        <p>Consulte la validez de este comprobante en <strong>www.sunat.gob.pe</strong></p>
    </div>
</body>
</html>
