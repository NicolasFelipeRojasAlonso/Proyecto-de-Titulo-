<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M15\M15SocioNotificacionesService;
use Illuminate\Http\Request;

class SocioNotificacionesController extends Controller
{
    public function index(Request $request, M15SocioNotificacionesService $servicio)
    {
        $leida = null;
        if ($request->has('leida')) {
            $raw = $request->query('leida');
            if ($raw === 'true' || $raw === '1') {
                $leida = true;
            } elseif ($raw === 'false' || $raw === '0') {
                $leida = false;
            } else {
                return response()->json(['message' => 'Filtro leida inválido.', 'code' => 'FILTRO_INVALIDO'], 422);
            }
        }

        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) $request->query('per_page', 20);
        if ($perPage > 100) {
            return response()->json(['message' => 'per_page máximo 100.', 'code' => 'FILTRO_INVALIDO'], 422);
        }

        $res = $servicio->listar($request->user(), $leida, $page, $perPage);

        return response()->json($res['body'], $res['status']);
    }

    public function marcarLectura(Request $request, string $id, M15SocioNotificacionesService $servicio)
    {
        $res = $servicio->marcarLectura($request->user(), $id);

        return response()->json($res['body'], $res['status']);
    }

    public function marcarLecturas(Request $request, M15SocioNotificacionesService $servicio)
    {
        $key = (string) $request->header('Idempotency-Key', '');
        $res = $servicio->marcarLecturasLote($request->user(), $key);

        return response()->json($res['body'], $res['status']);
    }
}