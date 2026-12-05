<?php

namespace App\Console\Commands;

use App\Models\ClientMetadata;
use App\Models\UserClientApp;
use App\Service\Notificaciones\notifiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class EnviarRecordatoriosPago extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notificaciones:recordatorios-pago {tipo=deuda : pago o deuda} {--prueba= : Cantidad de envios de prueba}';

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

    public function handle(notifiService $notifiService): int
    {
        $tipo = $this->argument('tipo');

        if (!in_array($tipo, ['pago', 'deuda'], true)) {
            $this->error('El tipo debe ser pago o deuda.');
            return Command::FAILURE;
        }

        // Modo de prueba para recordatorios generales
        if ($tipo === 'pago' && $this->option('prueba')) {

            $cantidad = (int) $this->option('prueba');

            if ($cantidad < 1 || $cantidad > 10000) {
                $this->error('La prueba debe ser de 1 a 10000 envíos.');
                return Command::FAILURE;
            }

            $this->warn("Iniciando prueba de {$cantidad} envíos al topic.");

            $exitos = 0;
            $inicio = microtime(true);

            for ($i = 1; $i <= $cantidad; $i++) {

                $enviado = $notifiService->enviarRecordatorioPagoGeneral();

                if ($enviado) {
                    $exitos++;
                }

                $this->output->write("\rEnvíos: {$i}/{$cantidad} | Aceptados: {$exitos}");
            }

            $tiempo = round(microtime(true) - $inicio, 2);

            $this->newLine(2);
            $this->info("Prueba finalizada.");
            $this->info("Solicitudes aceptadas: {$exitos}/{$cantidad}");
            $this->info("Tiempo total: {$tiempo} segundos");

            return Command::SUCCESS;
        }

        $this->info("Iniciando recordatorios: {$tipo}");

        $total = 0;
        $enviados = 0;

        UserClientApp::query()
            ->whereHas('clientMetadata')
            ->with('clientMetadata')
            ->chunkById(100, function ($usuarios) use ($notifiService, $tipo, &$total, &$enviados) {
                foreach ($usuarios as $usuario) {
                    $total++;
                    $servicios = [];

                    //Revisar clasificación y deuda de cada servicio del cliente
                    foreach ($usuario->clientMetadata as $metadata) {
                        $clasificacion = strtoupper(trim((string) data_get($metadata->metadata, 'cliente.clasificacion', '')));

                        //Si el cliente tiene clasificacion BAJA, no enviar notificacion
                        if ($clasificacion === 'BAJA') {
                            continue;
                        }

                        //Obtener deuda
                        $deuda = (float) data_get($metadata->metadata, 'cliente.deuda', 0);
                        $numero = data_get($metadata->metadata, 'cliente.cliente', $metadata->numero_cliente);
                        $nombre = data_get($metadata->metadata, 'cliente.nombre', 'Cliente');

                        //Agregar servicio a la lista
                        $servicios[] = [
                            'numero' => $numero,
                            'nombre' => $nombre,
                            'deuda' => max(0, $deuda),
                        ];
                    }

                    if (empty($servicios)) {
                        continue;
                    }

                    //Filtrar servicios con deuda
                    $conDeuda = array_values(array_filter($servicios, fn($s) => $s['deuda'] > 0));

                    //Si el tipo es deuda y no hay servicios con deuda, no enviar notificación
                    if ($tipo === 'deuda' && empty($conDeuda)) {
                        continue;
                    }
                    $nombre = $servicios[0]['nombre'] ?? 'Cliente';

                    // Recordatorio general de pago
                    if ($tipo === 'pago') {

                        $enviado = $notifiService->enviarRecordatorioPagoGeneral();

                        if ($enviado) {
                            $this->info('Recordatorio general de pago enviado al topic.');
                            return Command::SUCCESS;
                        }

                        $this->error('No se pudo enviar el recordatorio general.');
                        return Command::FAILURE;
                    } else {
                        //Si el tipo es deuda, enviar notificación con detalle de servicios con adeudo
                        $cantidad = count($conDeuda);
                        $totalDeuda = array_sum(array_column($conDeuda, 'deuda'));

                        $detalle = [];

                        //Crear notificaciones para servicios con adeudo
                        foreach ($conDeuda as $servicio) {
                            $detalle[] = "{$servicio['numero']}: adeudo de $" .
                                number_format($servicio['deuda'], 2);
                        }

                        $title = '¡Tienes pagos pendientes!';

                        $body = "Hola {$nombre}, tienes {$cantidad} " .
                            "servicio(s) con adeudo por $" .
                            number_format($totalDeuda, 2) . "\n" . implode("\n ", $detalle);
                    }

                    //Enviar notificación push 
                    $enviadosDispositivos = $notifiService->enviarRecordatorioDeuda(
                        (int) $usuario->id,
                        $title,
                        $body,
                        [
                            'tipo' => 'deuda',
                        ]
                    );

                    if ($enviadosDispositivos > 0) {
                        $enviados++;

                        Log::info('Recordatorio de deuda enviado', [
                            'user_id' => $usuario->id,
                            'dispositivos_aceptados' => $enviadosDispositivos,
                            'servicios_con_deuda' => count($conDeuda),
                        ]);
                    }
                }
            });

        $this->info("Usuarios revisados: {$total}");
        $this->info("Usuarios notificados: {$enviados}");

        return Command::SUCCESS;
    }
}
