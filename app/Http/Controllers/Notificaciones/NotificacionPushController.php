<?php

namespace App\Http\Controllers\Notificaciones;

use App\Http\Controllers\Controller;
use App\Models\UserDevicesToken;
use App\Service\Notificaciones\notifiService;
use App\Service\servicios\consultaApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificacionPushController extends Controller
{
    //

    protected $adeudoApiService;
    protected $notifiService;

    public function __construct(consultaApiService $adeudoApiService, notifiService $notifiService)
    {
        $this->adeudoApiService = $adeudoApiService;
        $this->notifiService = $notifiService;
    }
    public function saveTokenNoti(Request $request)
    {
        $request->validate([
            'fcm_token' => 'required|string',
            'device_type' => 'nullable|string'
        ]);

        $user = Auth::user();

        if (!$user) {
            return response()->json(['message' => 'Usuario no autenticado'], 401);
        }

        $device = UserDevicesToken::updateOrCreate(
            ['fcm_token' => $request->fcm_token],
            [
                'user_id' => $user->id,
                'device_type' => $request->device_type ?? 'android'
            ]
        );

        $sincronizado = $this->notifiService->sincronizarTopicRecordatoriosPago($user->id);

        return response()->json([
            'success' => true,
            'message' => 'Token de notificación guardado exitosamente.',
            'topic_sincronizado' => $sincronizado,
            'data' => $device
        ], 200);
    }

    public function deleteTokenNotifi(Request $request){
        $request->validate([
            'fcm_token' => 'required|string',
        ]);

        UserDevicesToken::where('user_id', Auth::id())
        ->where('fcm_token', $request->fcm_token)
        ->delete();

        return response()->json([
            'success'=> true,
            'message' => 'token desvinculado correctamente',
        ], 200);
    }

    public function testPushNotification(Request $request, notifiService $fcmService)
    {
        $request->validate([
            'user_id' => 'required|integer',
            'titulo' => 'required|string',
            'body' => 'required|string',
        ]);

        $enviado = $fcmService->enviarNotificacionPush(
            $request->user_id,
            $request->titulo,
            $request->body,
        );

        if ($enviado) {
            return response()->json([
                'success' => true,
                'message' => 'Notificación de prueba enviada al usuario.'
            ], 200);
        }

        return response()->json([
            'success' => false,
            'message' => 'No se pudo enviar, verifica los logs de Laravel.'
        ], 400);
    }

    public function probarAdeudo(){
        $resultado = $this->adeudoApiService->peticionAdeudoAPI(['011730', '012587']);
        return response()->json($resultado);
    }
}
