<?php

namespace App\Http\Controllers\User;

use App\Models\Service;
use App\Service\User\UserService;
use Illuminate\Http\Request;
use App\Service\servicios\validarService;
use App\Http\Controllers\Controller;
use App\Service\User\metadataService;
use Illuminate\Support\Facades\DB;
use App\Http\Requests\users\storeRequest;
use App\Http\Requests\users\updateRequest;
use App\Models\UserClientApp;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

//use Illuminate\Support\Facades\Log;

class UserController extends Controller
{

    protected $validarService;
    protected $userService;
    protected $metadataService;

    public function __construct(validarService $validarService, UserService $UserService, metadataService $metadataService)
    {
        $this->validarService = $validarService;
        $this->userService = $UserService;
        $this->metadataService = $metadataService;
    }

    public static $rulesUpdate = [
        'email' => 'nullable|email|max:50|unique:users_client_app,email,',
        'old_password' => 'required|string',
        'password'  => 'nullable|string|min:8',
    ];

    public function index()
    {
        //return User::all();
        return response()->json([
            'message' => 'Lista de usuarios',
            'data' => UserClientApp::all(),
            'servicios' => Service::all()
        ], 200);
    }

    //Crear cuenta
    public function store(storeRequest $request)
    {
        try {
            DB::beginTransaction();
            return $this->userService->existeCliente($request->numero_cliente);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'message' => 'Error al crear la cuenta',
                //'error'   => $e->getMessage(),
            ], 500);
        }
    }

    //obtener datos de un cliente por su numero de cliente
    public function clientePorNumero(Request $request, String $numero)
    {

        try {
            // Verificar que el numero_cliente pertenece al usuario
            $user = Auth::user();
            $servicio = Service::where('numero_cliente', $numero)
                ->where('user_id', $user->id)
                ->first();

            if (!$servicio) {
                return response()->json(['message' => 'Servicio no encontrado o no pertenece al usuario'], 404);
            }

            //$datosCliente = $this->validarService->validarClienteAPI($numero);
            $datosCliente = $this->metadataService->getMetadataForCliente($numero, $user);

            if ($datosCliente instanceof \Illuminate\Http\JsonResponse) {
                //Log::error('Error al obtener datos del cliente: ' . $datosCliente->getContent());
                return $datosCliente; // Retornar error si hubo problema al obtener datos
            }

            // devolver info local y externa
            return response()->json([
                //'servicio' => $servicio,
                'cliente' => $datosCliente["cliente"],
                'servicios' => $datosCliente["servicios"],
                //'numero_cliente' => $numero,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al obtener el cliente',
                //'error' => $e->getMessage()
            ], 500);
        }
    }

    public function clientePorNumeroActualizado(Request $request, String $numero)
    {

        try {
            // Verificar que el numero_cliente pertenece al usuario
            $user = Auth::user();
            $servicio = Service::where('numero_cliente', $numero)
                ->where('user_id', $user->id)
                ->first();

            if (!$servicio) {
                return response()->json(['message' => 'Servicio no encontrado o no pertenece al usuario'], 404);
            }
            $conexion = false;
            //$datosCliente = $this->validarService->validarClienteAPI($numero, true, $conexion);
            $datosCliente = $this->metadataService->refreshMetadataForCliente($user, $numero);

            return response()->json([
                'cliente' => $datosCliente["cliente"],
                'servicios' => $datosCliente["servicios"],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al obtener el cliente',
            ], 500);
        }
    }

    //actualizar contraseña
    public function update(updateRequest $request, $id)
    {
        try {
            DB::beginTransaction();
            $user = UserClientApp::findOrFail($id);
            return $this->userService->update($user, $request);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json([
                'message' => 'Error al actualizar la informacion',
                //'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function updateAvatar(Request $request)
    {
        try {
            $request->validate([
                'avatar_url' => ['required', 'url', 'max:500'],
            ]);

            $user = auth()->user();
            return $this->userService->updateAvatar($user, $request->avatar_url);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al actualizar el avatar',
                //'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function consultarEmail(storeRequest $request)
    {
        try {
            return $this->userService->consultarEmail($request->numero_cliente);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al crear la cuenta',
                //'error'   => $e->getMessage(),
            ], 500);
        }
    }


    public function destroy(Request $request)
    {
        $request->validate([
            'password' => ['required', 'string'],
        ]);


        $user = $request->user();
        if (!$user || !$user instanceof UserClientApp) {
            return response()->json([
                'message' => 'No se pudo identificar al usuario autenticado.',
            ], 401);
        }
        if (!Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'La contraseña actual es incorrecta.',
                'errors' => [
                    'password' => ['La contraseña actual es incorrecta.'],
                ],
            ], 422);
        }

        try {
            DB::transaction(function () use ($user) {
                $user->tokens()->delete();
                $user->delete();
            });

            return response()->json([
                'message' => 'La cuenta se eliminó correctamente.',
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'message' => 'No se encontró la cuenta.',
            ], 404);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'No fue posible eliminar la cuenta.',
            ], 500);
        }
    }
}
