<?php

namespace App\Service\User;

use App\Models\ClientMetadata;
use App\Models\UserClientApp;
use App\Service\Notificaciones\notifiService;
use App\Service\servicios\consultaApiService;
use App\Service\servicios\validarService;
use Illuminate\Support\Facades\Cache;

class metadataService
{
    protected $consultarApiService;
    protected $validarService;
    protected $notifiService;
    const TTL_HOURS = 1;

    public function __construct(consultaApiService $consultaApiService, validarService $validarService, notifiService $notifiService)
    {
        $this->consultarApiService = $consultaApiService;
        $this->validarService = $validarService;
        $this->notifiService = $notifiService;
    }

    public function getMetadataForCliente(string $numeroCliente, UserClientApp $user)
    {
        //datos de cache
        $cacheKey = $this->getCacheKey($user, $numeroCliente);

        //buscar en cache
        $cachedMetadata = cache()->get($cacheKey);
        if ($cachedMetadata) {
            return $cachedMetadata;
        }

        //Buscar registro existente
        $clientMetadata = ClientMetadata::where('user_id', $user->id)
            ->where('numero_cliente', $numeroCliente)
            ->first();

        //Si no existe → crear
        if (!$clientMetadata) {
            return $this->refreshMetadataForCliente($user, $numeroCliente);
        }

        //TTL
        if ($this->isExpired($clientMetadata)) {
            try {
                return $this->refreshMetadataForCliente($user, $numeroCliente);
            } catch (\Exception $e) {
                return $clientMetadata->metadata;
            }
        }

        Cache::put($cacheKey, $clientMetadata->metadata, now()->addHours(self::TTL_HOURS));
        return $clientMetadata->metadata;
    }

    // Verificar si el metadata ha expirado 1 hora
    private function isExpired(ClientMetadata $clientMetadata)
    {
        if (!$clientMetadata->last_updated_at) return true;

        return $clientMetadata->last_updated_at
            ->addHours(self::TTL_HOURS)
            ->isPast();
    }


    //actualizar metadata sino la crea
    public function refreshMetadataForCliente(UserClientApp $user, string $numeroCliente)
    {
        $data =  $this->consultarApiService->peticionAPI($numeroCliente, 'false');

        if (!$data) {
            throw new \Exception('Error al consultar API');
        }


        $clientMetadata = ClientMetadata::updateOrCreate(
            [
                'user_id' => $user->id,
                'numero_cliente' => $numeroCliente
            ],
            [
                'metadata' => $data,
                'last_updated_at' => now()
            ]
        );

        try {
            $this->notifiService->sincronizarTopicRecordatoriosPago($user->id);
        } catch (\Exception $e) {
            // Manejar la excepción si es necesario
            //Log::error('Error al sincronizar topic de recordatorios de pago: ' . $e->getMessage());
        }

        $cacheKey = $this->getCacheKey($user, $numeroCliente);
        // Guardar en cache
        Cache::put($cacheKey, $clientMetadata->metadata, now()->addHours(self::TTL_HOURS));
        return $clientMetadata->metadata;
    }

    //obtener metadata de la cache
    private function getCacheKey(UserClientApp $user, string $numeroCliente)
    {
        return "client_metadata_{$user->id}_{$numeroCliente}";
    }

    //eliminar metadata de cache y base de datos
    public function eliminarMetadata(UserClientApp $user, string $numeroCliente)
    {
        $cacheKey = $this->getCacheKey($user, $numeroCliente);
        Cache::forget($cacheKey);
        ClientMetadata::where('user_id', $user->id)->where('numero_cliente', $numeroCliente)->delete();
    }
}
