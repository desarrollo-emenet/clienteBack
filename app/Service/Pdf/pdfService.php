<?php

namespace App\Service\Pdf;

use App\Service\User\metadataService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class pdfService
{
    protected $metadataService;
    public function __construct(metadataService $metadataService)
    {
        $this->metadataService = $metadataService;
    }
    public function informeTrimestral(String $numero)
    {
        $user = Auth::user();

        $datosCliente = $this->metadataService
            ->getMetadataForCliente($numero, $user);

        $datosInforme = $this->prepararDatosInforme($datosCliente);

        $pdf = Pdf::loadView('pdf.informe', $datosInforme);

        $pdfIn = $pdf->output();

        return response($pdfIn, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="informe.pdf"',
            'Access-Control-Expose-Headers' => 'Content-Disposition',
        ]);
    }

    public function prepararDatosInforme(array $datosCliente): array
    {
        $cliente = $datosCliente['cliente'] ?? [];
        $servicios = $datosCliente['servicios'] ?? [];

        // Cliente
        $numeroCliente = $cliente['cliente'] ?? 'N/A';
        $nombreCliente = ucwords(strtolower($cliente['nombre'] ?? 'N/A'));

        $direccion = ucwords(strtolower($cliente['direccion'] ?? ''));
        $colonia = ucwords(strtolower($cliente['colonia'] ?? ''));
        $municipio = ucwords(strtolower($cliente['municipio'] ?? ''));
        $estado = ucwords(strtolower($cliente['estado'] ?? ''));
        $codigoPostal = $cliente['codigoPostal'] ?? '50000';

        $correo = $cliente['correo'] ?? '';

        // Servicios
        $serviciosContratados = [];

        if (!empty($servicios['internet'])) {
            $precioInternet = (float) ($servicios['internet']['precio'] ?? 0);

            if ($precioInternet > 0) {
                $serviciosContratados[] = [
                    'tipo' => 'Internet',
                    'detalle' => $cliente['nombrePlan'] ?? 'Servicio de Internet',
                    'cantidad' => 1,
                    'precio' => $precioInternet,
                ];
            }
        }

        if (!empty($servicios['camaras'])) {
            $cantidadCamaras = (int) ($servicios['camaras']['canServicios'] ?? 0);
            $precioCamara = (float) ($servicios['camaras']['precio'] ?? 0);

            if ($cantidadCamaras > 0 && $precioCamara > 0) {
                $serviciosContratados[] = [
                    'tipo' => 'Cámaras',
                    'detalle' => $cantidadCamaras . ' cámara(s)',
                    'cantidad' => $cantidadCamaras,
                    'precio' => $precioCamara,
                ];
            }
        }

        if (!empty($servicios['telefono'])) {
            $cantidadTelefonos = (int) ($servicios['telefono']['canServicios'] ?? 0);
            $precioTelefonos = (float) ($servicios['telefono']['precio'] ?? 0);

            if ($cantidadTelefonos > 0 && $precioTelefonos > 0) {
                $serviciosContratados[] = [
                    'tipo' => 'Telefono',
                    'detalle' => $cantidadTelefonos . ' telefono(s)',
                    'cantidad' => $cantidadTelefonos,
                    'precio' => $precioTelefonos,
                ];
            }
        }

        if (!empty($servicios['cuentasTv'])) {
            $cantidadCuentasTv = (int) ($servicios['cuentasTv']['canServicios'] ?? 0);
            $precioCuentasTv = (float) ($servicios['cuentasTv']['precio'] ?? 0);

            if ($cantidadCuentasTv > 0 && $precioCuentasTv > 0) {
                $serviciosContratados[] = [
                    'tipo' => 'CuentasTv',
                    'detalle' => $cantidadCuentasTv . ' cuenta(s)',
                    'cantidad' => $cantidadCuentasTv,
                    'precio' => $precioCuentasTv,
                ];
            }
        }

        $cantidadServicios = count($serviciosContratados);

        $totalServicios = collect($serviciosContratados)
            ->sum(function ($servicio) {
                return ($servicio['cantidad'] ?? 0) * ($servicio['precio'] ?? 0);
            });

        // Estado de cuenta: últimos 3 meses
        $estadoCuenta = $servicios['estadoCuenta'] ?? [];

        $ultimosTres = collect($estadoCuenta)
            ->take(-3)
            ->values()
            ->map(function ($item) {
                $item['fechaEmision'] = str_replace(
                    '-',
                    '/',
                    $item['fechaEmision'] ?? ''
                );

                return $item;
            });

        $totalTrimestral = $ultimosTres->sum(function ($item) {
            return (float) ($item['importe'] ?? 0);
        });

        if ($ultimosTres->count() > 0) {
            $primerPeriodo = $ultimosTres->first()['mensualidad'] ?? '';
            $ultimoPeriodo = $ultimosTres->last()['mensualidad'] ?? '';

            $periodo = $primerPeriodo;

            if ($primerPeriodo !== $ultimoPeriodo) {
                $periodo .= ' - ' . $ultimoPeriodo;
            }
        } else {
            $periodo = 'Sin información';
        }

        // Deuda
        $deuda = (float) ($cliente['deuda'] ?? 0);
        $tieneDeuda = $deuda > 0;

        $mesesAdeudo = 0;

        if ($totalServicios > 0 && $deuda > 0) {
            $mesesAdeudo = (int) ceil($deuda / $totalServicios);
        }

        $fechaEmision = now()->format('d/m/Y');

        $listaServicios = collect($serviciosContratados)
            ->map(function ($s) {
                return [
                    'tipo' => $s['tipo'] ?? 'Servicio',
                    'detalle' => $s['detalle'] ?? '',
                    'importe' => (float) ($s['cantidad'] ?? 1)
                        * (float) ($s['precio'] ?? 0),
                ];
            });

        $listaPagos = $ultimosTres->map(function ($p) {
            return [
                'fecha' => $p['fechaEmision'] ?? 'N/A',
                'mensualidad' => $p['mensualidad'] ?? 'N/A',
                'importe' => (float) ($p['importe'] ?? 0),
            ];
        });

        $domicilio = implode('<br>', array_filter([
            implode(', ', array_filter([$direccion])),
            implode(', ', array_filter([$colonia, $municipio])),
            implode(', ', array_filter([$estado, $codigoPostal]))
        ]));

        $primerServicio = $listaServicios->first();

        $countPagos = $listaPagos->count();
        $columnas = max(3, $countPagos);
        $colWidth = floor(100 / $columnas);

        $iconos = [
            'wifi' => 'data:image/png;base64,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',
            'check' => 'data:image/png;base64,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',
            'alerta' => 'data:image/png;base64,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',
        ];

        return [
            // Cliente
            'numeroCliente' => $numeroCliente,
            'nombreCliente' => $nombreCliente,
            'direccion' => $direccion,
            'colonia' => $colonia,
            'municipio' => $municipio,
            'estado' => $estado,
            'domicilio' => $domicilio,
            'correo' => $correo,

            // Servicios
            'serviciosContratados' => $serviciosContratados,
            'listaServicios' => $listaServicios,
            'cantidadServicios' => $cantidadServicios,
            'totalServicios' => $totalServicios,
            'primerServicio' => $primerServicio,

            // Historial de pagos
            'ultimosTres' => $ultimosTres,
            'listaPagos' => $listaPagos,
            'totalTrimestral' => $totalTrimestral,
            'countPagos' => $countPagos,
            'columnas' => $columnas,
            'colWidth' => $colWidth,

            // Deuda
            'deuda' => $deuda,
            'tieneDeuda' => $tieneDeuda,
            'mesesAdeudo' => $mesesAdeudo,

            // Informe
            'iconos' => $iconos,
            'periodo' => $periodo,
            'fechaEmision' => $fechaEmision,
        ];
    }
}
