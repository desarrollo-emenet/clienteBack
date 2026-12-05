<?php

namespace App\Service\servicios;

use App\Models\UserClientApp;
use Symfony\Component\HttpFoundation\JsonResponse;

class validarService
{
    protected $consultaApiService;

    public function __construct(consultaApiService $consultaApiService)
    {
        $this->consultaApiService = $consultaApiService;
    }


    public function validarClienteCompleto(string $numeroCliente)
    {
        // Validar con API
        $clienteData = $this->validarClienteAPI($numeroCliente, true, true);
        //Log::info('clienteData', ['data' => $clienteData]);
        if ($clienteData instanceof JsonResponse) return $clienteData; // Error en API


        $clienteEmail = $this->obtenerEmail($clienteData);
        //Log::info('clienteEmail en valida cliente', ['email' => $clienteEmail]);
        if ($clienteEmail instanceof JsonResponse) return $clienteEmail; // Error al obtener email

        // retornar datos
        return [
            'cliente' => $numeroCliente,
            'email' => $clienteEmail
            // 'clienteData' => $clienteData,
        ];
    }

    //Validar numero de cliente con la API
    public function validarClienteAPI(string $numeroCliente, bool $verificarBaja = true, bool $conexion = true)
    {
        $clienteData = $this->consultaApiService->peticionAPI($numeroCliente, $conexion);
        if (!$clienteData) return response()->json([
            'success' => "error",
            'message' => 'Error al obtener datos externos',
        ], 500);

        //Verificar clasificación de baja
        if (!$verificarBaja) return $clienteData;

        $clasificacion = $clienteData['cliente']['clasificacion'] ?? null;
        if ($clasificacion == 'BAJA') return response()->json([
            'success' => "error",
            'message' => 'Este servicio está dado de baja y no puede registrarse'
        ], 404);

        return $clienteData;
    }

    public static function obtenerEmail(array $clienteData): string|JsonResponse
    {
        $email = $clienteData['cliente']['correo'] ?? null;

        //$email = 'crismart12ne@gmail.com';
        //$email = 'mcid653@gmail.com';

        if (!filter_var(trim($email), FILTER_VALIDATE_EMAIL)) return response()->json([
            'success' => "error",
            'message' => 'El correo del cliente no es valido o no esta registrado.'
        ], 422);

        return $email;
    }

    public static function validarCorreoDisponible(string $email): ?JsonResponse
    {
        if (UserClientApp::where('email', $email)->exists()) {
            return response()->json([
                'message' => 'El correo de este cliente ya ha sido registrado',
            ], 409);
        }
        return null;
    }
}
