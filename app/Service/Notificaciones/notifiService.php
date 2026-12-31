<?php

namespace App\Service\Notificaciones;

use App\Models\ClientMetadata;
use App\Models\UserClientApp;
use App\Models\UserDevicesToken;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Exception\Messaging\InvalidArgument;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;
use Kreait\Laravel\Firebase\Facades\Firebase;

class notifiService
{
    protected $messaging;

    public function __construct()
    {
        $this->messaging = Firebase::messaging();
    }

    /**
     * Envía una notificación push personalizada a todos los dispositivos de un usuario.
     * 
     * @param int $userId ID del usuario en SQL Server
     * @param string $title Título visible de la notificación
     * @param string $body Mensaje/Cuerpo visible de la notificación
     * @param array $extraData Datos clave-valor para Angular (ej: ['tipo' => 'pago'])
     */

    public function enviarNotificacionPush(int $userId, string $title, string $body, array $extraData = [])
    {
        //verificar clasificacion
        if (!$this->clientePuedeRecibirNotificaciones($userId)) {
            return false;
        }
        //obtener toquen de la base de datos
        $tokens = UserDevicesToken::where('user_id', $userId)->pluck('fcm_token')->toArray();
        if (empty($tokens)) {
            Log::warning("No se encontraron dispositivos registrados para el usuario ID: {$userId}");
            return false;
        }

        $exitos = 0;

        $messages = [];
        foreach ($tokens as $token) {
            try {
                $message = CloudMessage::fromArray([
                    'token' => $token,
                    'notification' => [
                        'title' => $title,
                        'body'  => $body,
                    ],
                    'data' => $extraData,
                ]);

                $this->messaging->send($message);
                $exitos++;
            } catch (NotFound $e) {
                UserDevicesToken::where('fcm_token', $token)->delete();
                Log::info('Token FCM no registrado; se eliminó de la base de datos.');
            } catch (InvalidArgument $e) {
                UserDevicesToken::where('fcm_token', $token)->delete();
                Log::info("Token inválido removido automáticamente de la base de datos." . $e->getMessage());
            } catch (\Exception $e) {
                Log::error("Error enviando a un token específico: " . $e->getMessage());
                Log::error("Error real de Firebase FCM: " . $e->getMessage());
            }
        }
        Log::info("Proceso de notificaciones terminado para usuario {$userId}. Exitosos: {$exitos} de " . count($tokens));

        return $exitos > 0;
    }

    public function enviarRecordatorioDeuda(
        int $userId,
        string $title,
        string $body,
        array $extraData = []
    ): int {

        $tokens = UserDevicesToken::where('user_id', $userId)
            ->pluck('fcm_token')->unique()->values()->toArray();

        if (empty($tokens)) {
            return 0;
        }
        $exitos = 0;
        foreach ($tokens as $token) {
            try {
                $message = CloudMessage::withTarget('token', $token)
                    ->withNotification(Notification::create($title, $body))
                    ->withData(array_map('strval', $extraData));
                $this->messaging->send($message);
                $exitos++;
            } catch (NotFound $e) {
                UserDevicesToken::where('fcm_token', $token)->delete();
            } catch (InvalidArgument $e) {
                UserDevicesToken::where('fcm_token', $token)->delete();
            } catch (\Throwable $e) {
                /*Log::error('Error enviando recordatorio de deuda', [
                    'user_id' => $userId,
                    'error' => $e->getMessage(),
                ]);*/
            }
        }
        return $exitos;
    }

    //Envía un recordatorio general de pago a todos los usuarios suscritos al topic 'recordatorios_pago'.
    public function enviarRecordatorioPagoGeneral(): bool
    {
        try {
            $message = CloudMessage::withTarget(
                'topic',
                'recordatorios_pago'
            )
                ->withNotification(Notification::create(
                    '¡Recuerda tu pago emenet!',
                    '¡Hola! recuerda realizar tu pago en las fechas del 1 al 5 de cada mes.'
                ))
                ->withData([
                    'tipo' => 'recordatorio_pago',
                ]);

            $this->messaging->send($message);

            return true;
        } catch (\Throwable $e) {

            Log::error('Error enviando recordatorio general', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }


    public function sincronizarTopicRecordatoriosPago(int $userId): bool
    {
        $topic = 'recordatorios_pago';

        try {
            // Obtener los servicios del cliente
            $usuario = UserClientApp::with('clientMetadata')
                ->find($userId);

            if (!$usuario) {
                return false;
            }

            $metadata = $usuario->clientMetadata;

            // Sin servicios registrados, no debe recibir recordatorios
            if ($metadata->isEmpty()) {
                return true;
            }

            // Comprobar si tiene al menos un servicio que no sea BAJA
            $tieneServicioActivo = $metadata->contains(function ($item) {
                $clasificacion = strtoupper(trim((string) data_get(
                    $item->metadata,
                    'cliente.clasificacion',
                    ''
                )));

                return $clasificacion !== '' && $clasificacion !== 'BAJA';
            });

            // Obtener los tokens de sus dispositivos
            $tokens = UserDevicesToken::where('user_id', $userId)
                ->pluck('fcm_token')
                ->unique()
                ->values()
                ->toArray();

            if (empty($tokens)) {
                return true;
            }

            // Agrupar máximo 1000 tokens por operación
            foreach (array_chunk($tokens, 1000) as $lote) {

                if ($tieneServicioActivo) {
                    $this->messaging->subscribeToTopic($topic, $lote);
                } else {
                    $this->messaging->unsubscribeFromTopic($topic, $lote);
                }
            }

            return true;
        } catch (\Throwable $e) {

            Log::error('Error sincronizando topic de recordatorios', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function clientePuedeRecibirNotificaciones(int $userId): bool
    {
        $registro = ClientMetadata::where('user_id', $userId)->first();
        if (!$registro || !is_array($registro->metadata)) {
            Log::warning('No se pudo verificar la clasificación del cliente', [
                'user_id' => $userId
            ]);
            return false;
        }

        $clasificacion = strtoupper(trim(
            data_get($registro->metadata, 'cliente.clasificacion', '')
        ));

        if ($clasificacion === '') {
            Log::warning('El cliente no tiene clasificación registrada', [
                'user_id' => $userId
            ]);
            return false;
        }

        if ($clasificacion === 'BAJA') {
            Log::info('Notificación omitida: cliente con clasificación BAJA', [
                'user_id' => $userId
            ]);
            return false;
        }

        return true;
    }
}
