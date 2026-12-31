<?php

namespace App\Service\servicios;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class consultaApiService
{
    public static function peticionAPI(string $numeroCliente, string $conexion)
    {
        $web_key = env('API_WEB');
        $web_url = env('API_URL');

        $peticion = Http::withHeaders([
            'Accept' => 'application/json',
            'x-web-key' => $web_key
        ])->withoutVerifying()
            ->get($web_url . "/" . $numeroCliente . '?conexion=' . $conexion);

        if ($peticion->failed()) {
            Log::error('Error en la petición a la API: ' . $peticion->body());
            return []; // Retornar null para indicar error en la petición
        }
        return $peticion->json();
    }

    public function peticionAdeudoAPI(array $clientes)
    {
        $web_key = env('API_WEB');
        $web_url = env('API_URL');

        $peticion = Http::withHeaders([
            'Accept' => 'application/json',
            'x-web-key' => $web_key
        ])->withoutVerifying()
            ->asForm()
            ->post($web_url . '-adeudo', [
                'clientes' => $clientes
            ]);

       if ($peticion->failed()) {
        Log::error('Error en la petición a la API de adeudos', [
            'status' => $peticion->status(),
            'respuesta' => $peticion->body()
        ]);

        return [];
    }

    return $peticion->json();
    }
}
