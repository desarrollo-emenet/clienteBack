<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Informe trimestral</title>
    <style>
        {!! file_get_contents(resource_path('views/pdf/informe.css')) !!}
    </style>
</head>

<body>
    <div class="page">
            <div class="header">
                <table class="grid">
                    <tr>
                        <td style="width: 24%;">
                            <img src="https://clientes.emenet.mx/assets/img/emenetLogo.png" alt="emenet"
                                class="top-logo">
                        </td>

                        <td style="width: 46%;">
                            <div class="main-title">Informe Trimestral</div>
                        </td>
                        <td class="header-meta" style="width: 30%;">
                            <div>Periodo: <strong>{{ $periodo ?? '' }}</strong></div>
                            <div>Emisión: <strong>{{ $fechaEmision ?? '' }}</strong></div>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="content">
                <div class="card client-card avoid-break">
                    <table class="grid">
                        <tr>
                            <td class="client-info" style="width: 64%;">
                                <div class="client-name">{{ $nombreCliente ?? '' }}</div>
                                <div class="client-number">No. Cliente: <strong>{{ $numeroCliente ?? '' }}</strong></div>
                                <div class="client-meta">{!! $domicilio ?? '' !!}</div>
                                <!--<br>
                                @if(!empty($correo))
                                    <div class="client-meta">{{ $correo }}</div>
                                @endif-->
                            </td>

                            <td style="width: 36%;">
                                <div class="barcode-box">
                                    <img src="https://clientes.emenet.mx/assets/img/FormasPago/barcode.webp"
                                        alt="Código de barras" class="barcode-img">
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="status-card {{ $tieneDeuda ? 'status-debt' : 'status-ok' }} avoid-break">
                    <table class="grid">
                        <tr>                            
                            <td style="width: 64%;">
                                @if($tieneDeuda)
                                    <div class="status-title">Tienes un saldo pendiente</div>
                                    <div class="status-sub">
                                        @if($mesesAdeudo > 0)
                                            <strong>{{ $mesesAdeudo }}{{ $mesesAdeudo === 1
                                            ? ' mensualidad pendiente': ' mensualidades pendientes' }}</strong> de pago.
                                        @else
                                            Tu cuenta presenta un saldo pendiente de pago.
                                        @endif
                                    </div>
                                @else
                                    <div class="status-title">Tu cuenta está al corriente</div>
                                    <div class="status-sub">Sin adeudo. Gracias por tu preferencia.</div>
                                @endif
                            </td>
                            <td class="status-amount-col" style="width: 28%;">
                                <div class="status-amount-label">Saldo pendiente</div>
                                <div class="status-amount">${{ number_format($deuda, 2) }}</div>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="card service-card avoid-break">
                    <table class="grid">
                        <tr>
                            <td style="width: 8%;">
                                <img src="{{ $iconos['wifi'] }}" alt="" class="main-icon">
                            </td>

                            <td class="service-detail-col" style="width: 64%;">
                                <div class="kicker">
                                    {{ $cantidadServicios > 1 ? 'Servicios contratados': 'Servicio contratado' }}
                                </div>

                                @if($cantidadServicios > 1)
                                    <table class="grid service-list">
                                        @foreach($listaServicios as $servicio)
                                            <tr>
                                                <td class="service-line" style="width: 78%;">
                                                    <strong>{{ $servicio['tipo'] }}</strong>
                                                    @if($servicio['detalle'] !== '')
                                                        <span class="service-sub">· {{ $servicio['detalle'] }}</span>
                                                    @endif
                                                </td>
                                                <td class="service-line-price" style="width: 22%;">
                                                    ${{ number_format($servicio['importe'], 2) }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </table>
                                @else
                                    <div class="service-name">{{ $primerServicio['tipo'] ?? 'Servicio' }}</div>

                                    @if(!empty($primerServicio['detalle']))
                                        <div class="service-sub">{{ $primerServicio['detalle'] }}</div>
                                    @endif
                                @endif
                            </td>

                            <td style="width: 28%;">
                                <div class="price-box">
                                    <div class="price-label">Pago mensual</div>
                                    <div class="price-amount">${{ number_format($totalServicios, 2) }}</div>
                                    <div class="price-unit">al mes</div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="history avoid-break">
                    <table class="grid section-head">
                        <tr>
                            <td style="width: 60%;">
                                <div class="section-title">Historial de pagos del trimestre</div>
                            </td>

                            <td class="total-col" style="width: 40%;">
                                Total trimestral: <strong>${{ number_format($totalTrimestral, 2) }}</strong>
                            </td>
                        </tr>
                    </table>

                    @if($countPagos > 0)
                        {{-- <table class="grid">
                            <tr>
                                @foreach($listaPagos as $item)
                                    <td class="pay-col" style="width: {{ $colWidth }}%;">
                                        <div class="pay-card">
                                            <!--<img src="{{ $iconos['check'] }}" alt="" class="pay-check">-->
                                            <div class="pay-month">{{ $item['mensualidad'] }}</div>
                                            <div class="pay-amount">${{ number_format($item['importe'], 2) }}</div>
                                            <div class="pay-date">Fecha: {{ $item['fecha'] }}</div>
                                        </div>
                                    </td>
                                @endforeach

                                @for($i = $countPagos; $i < $columnas; $i++)
                                    <td class="pay-col" style="width: {{ $colWidth }}%;"></td>
                                @endfor
                            </tr>
                        </table> --}}

                        <table class="payments-table">
                            <thead>
                                <tr>
                                    <th style="width: 40%;">Mensualidad</th>
                                    <th style="width: 30%;" class="text-right">Importe</th>
                                    <th style="width: 30%;" class="text-right">Fecha de pago</th>
                                </tr>
                            </thead>

                            <tbody>
                                @foreach($listaPagos as $item)
                                    <tr>
                                        <td class="pay-month">{{ $item['mensualidad'] }}</td>
                                        <td class="pay-amount text-right">${{ number_format($item['importe'], 2) }}</td>
                                        <td class="pay-date text-right">{{ $item['fecha'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="empty-note">No hay información disponible para los últimos tres meses.</div>
                    @endif
                </div>

                <div class="methods avoid-break">
                    <div class="section-head">
                        <span class="section-title">Formas de pago</span>
                        <span class="section-subtitle">Elige la opción que te resulte más conveniente.</span>
                    </div>


                    <table class="grid">
                        <tr>
                            <td class="method-col" style="width: 33%;">
                                <div class="method-card">
                                    <div class="method-name">Transferencia o depósito</div>
                                    <div class="method-desc">En tu banco favorito.</div>
                                    <div class="method-logos">
                                        <img src="https://clientes.emenet.mx/assets/img/FormasPago/hsbc.webp" alt="HSBC"class="pay-logo">
                                        <img src="https://clientes.emenet.mx/assets/img/FormasPago/spei.webp" alt="SPEI"class="pay-logo">
                                    </div>

                                    <div class="method-data">
                                        Cuenta: <strong>4062409131</strong><br>
                                        CLABE: <strong>021453040624091311</strong>
                                    </div>
                                </div>
                            </td>

                            <td class="method-col" style="width: 33%;">
                                <div class="method-card">
                                    <div class="method-name">Pago en establecimientos</div>
                                    <div class="method-desc">Acude a las tiendas autorizadas.</div>
                                    <div class="method-logos">
                                        <img src="https://clientes.emenet.mx/assets/img/FormasPago/oxxo.webp" alt="OXXO"class="pay-logo-oxxo">
                                    </div>

                                    <div class="method-data">
                                        Ref: <strong>4741764001982278</strong><br>OXXO, Ahorro, Bienestar
                                    </div>
                                </div>
                            </td>

                            <td class="method-col" style="width: 33%;">
                                <div class="method-card">
                                    <div class="method-name">Pago en línea</div>
                                    <div class="method-desc">Desde nuestro portal.</div>
                                    <div class="method-logos">
                                        <span class="portal-link">mi.emenet.mx</span>
                                    </div>
                                    <div class="method-data">Embot:<br><strong>713 347 5658</strong></div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="promo-card avoid-break1">
                    <table class="grid">
                        <tr>
                            {{-- <td class="promo-main-col" style="width: 50%;">
                                <img src="{{ public_path('img/portadaFB.jpeg') }}" alt="Conoce más en emenet" class="promo-img">
                            </td> --}}
                            <td class="promo-main-col" style="width: 100%;">
                                <img src="{{ public_path('img/portadaFB3.png') }}" alt="Conoce más en emenet" class="promo-img">
                            </td>
                        </tr>
                    </table>
                </div>

            </div>

            <div class="footer avoid-break">
                <table class="grid">
                    <tr>
                        <td class="footer-left" style="width: 30%;">
                            Contáctanos<br> <strong>713 133 4557 Ext. 1</strong>
                        </td>
                        <td class="footer-center" style="width: 40%;">
                            <div class="footer-brand">emenet comunicaciones</div>
                            <div class="footer-legal">IPTVTEL comunicaciones S. DE R.L. DE C.V.</div>
                        </td>
                        <td class="footer-right" style="width: 30%;">emenet.mx</td>
                    </tr>
                </table>
            </div>
        </div>
</body>
</html>