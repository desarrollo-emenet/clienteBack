<?php

namespace App\Console\Commands;

use App\Models\ClientMetadata;
use App\Models\Service;
use App\Models\UserClientApp;
use App\Service\Notificaciones\notifiService;
use App\Service\servicios\consultaApiService;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class EnviarRecordatoriosPago extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notificaciones:recordatorios-pago {tipo=pago : pago o deuda}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Envía recordatorios de pago';

    /**
     * Execute the console command.
     *
     * @return int
     */

    public function handle(notifiService $notifiService, consultaApiService $adeudoApiService): int
    {
        $tipo = $this->argument('tipo');

        if (!in_array($tipo, ['pago', 'deuda'], true)) {
            $this->error('El tipo debe ser pago o deuda.');
            return Command::FAILURE;
        }


        if ($tipo === 'pago') {
            $this->info('Enviando recordatorio general de pago...');
            $enviado = $notifiService->enviarRecordatorioPagoGeneral();
            if ($enviado) {
                $this->info('Recordatorio general enviado correctamente al topic.');
                return Command::SUCCESS;
            }
            $this->error('No se pudo enviar el recordatorio general.');
            return Command::FAILURE;
        }
        $this->info("Consultando adeudos de los clientes...");

        // acumula los servicios con deuda agrupados por usuario.
        $usuariosConAdeudo = [];

        $totalServicios = 0;
        $peticionesApi = 0;
        $erroresApi = 0;

        Service::query()
            ->select('id', 'user_id', 'numero_cliente')->orderBy('id')
            ->chunkById(500, function ($servicios) use (
                $adeudoApiService, &$usuariosConAdeudo, &$totalServicios, &$peticionesApi, &$erroresApi
            ) {
                $numerosClientes = $servicios
                    ->pluck('numero_cliente')
                    ->map(fn($numero) => trim((string) $numero))
                    ->filter()->unique()->values()->toArray();

                if (empty($numerosClientes)) { return; }

                $totalServicios += count($numerosClientes);

                $usuarioPorNumero = $servicios
                    ->mapWithKeys(function ($servicio) {
                        return [
                            trim((string) $servicio->numero_cliente) => $servicio->user_id
                        ];
                    })
                    ->toArray();

                try {
                    // Consultar la API de adeudos.
                    $respuesta = $adeudoApiService->peticionAdeudoAPI( $numerosClientes );
                    $peticionesApi++;

                    $clientesConDeuda = $respuesta['cliente'] ?? [];
                    foreach ($clientesConDeuda as $cliente) {
                        $numero = trim((string) data_get($cliente, 'cliente', ''));
                        $nombre = data_get($cliente, 'nombre', 'Cliente');
                        $deuda = (float) data_get($cliente, 'deuda', 0);

                        // Ignorar respuestas sin número o sin adeudo.
                        if ($numero === '' || $deuda <= 0) { continue; }

                        // Verificar que el servicio esté registrado en nuestra BD.
                        if (!isset($usuarioPorNumero[$numero])) { continue; }
                        $userId = $usuarioPorNumero[$numero];

                        // Crear agrupación del usuario si todavía no existe.
                        if (!isset($usuariosConAdeudo[$userId])) {
                            $usuariosConAdeudo[$userId] = [
                                'nombre' => $nombre,
                                'servicios' => []
                            ];
                        }

                        // Agregar el servicio con adeudo.
                        $usuariosConAdeudo[$userId]['servicios'][] = [
                            'numero' => $numero,
                            'nombre' => $nombre,
                            'deuda' => $deuda
                        ];
                    }
                } catch (Exception $e) {
                    $erroresApi++;
                    Log::error('Error consultando API de adeudos', [
                        'error' => $e->getMessage(),
                        'clientes' => $numerosClientes
                    ]);
                }
            });

        //ENVIAR NOTIFICACIONES POR USUARIO
        $this->info('Procesando notificaciones personalizadas...');

        //$usuariosNotificados = 0;
        //$dispositivosAceptados = 0;

        foreach ($usuariosConAdeudo as $userId => $datos) {
            $servicios = $datos['servicios'];
            if (empty($servicios)) { continue; }

            $nombre = $datos['nombre'] ?? 'Cliente';

            // Cantidad de servicios con adeudo.
            $cantidad = count($servicios);

            // Sumar el adeudo de todos los servicios del usuario.
            $totalDeuda = array_sum(
                array_column($servicios, 'deuda')
            );

            // Crear el detalle individual de cada servicio.
            $detalle = [];

            foreach ($servicios as $servicio) {
                $detalle[] = "Servicio {$servicio['numero']}: adeudo de $" .
                    number_format($servicio['deuda'], 2);
            }

            // Estructura del mensaje.
            $title = '¡Tienes pagos pendientes!';

            $body = "Hola {$nombre}, tienes {$cantidad} " .
                "servicio(s) con adeudo por $" .
                number_format($totalDeuda, 2) . "\n" .
                implode("\n", $detalle);


            $enviados = $notifiService->enviarRecordatorioDeuda( (int) $userId, $title, $body, [ 'tipo' => 'deuda', ] );

            /*if ($enviados > 0) {
                $usuariosNotificados++;
                $dispositivosAceptados += $enviados;

                Log::info('Recordatorio de deuda enviado', [
                    'user_id' => $userId,
                    'servicios_con_deuda' => $cantidad,
                    'total_deuda' => $totalDeuda,
                    'dispositivos_aceptados' => $enviados
                ]);
            }*/
        }

        /*$this->newLine();

        $this->info('Proceso de recordatorios finalizado.');
        $this->info("Servicios consultados: {$totalServicios}");
        $this->info("Peticiones a la API: {$peticionesApi}");
        $this->info("Errores de API: {$erroresApi}");
        $this->info("Usuarios con adeudo: " . count($usuariosConAdeudo));
        $this->info("Usuarios notificados: {$usuariosNotificados}");
        $this->info("Dispositivos aceptados: {$dispositivosAceptados}");*/

        return $erroresApi > 0
            ? Command::FAILURE
            : Command::SUCCESS;
    }
}
