<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M15\M15DirectorioNotificacionesService;
use Illuminate\Http\Request;

class DirectorioNotificacionesController extends Controller
{
    public function index(Request $request, M15DirectorioNotificacionesService $servicio)
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) $request->query('per_page', 20);
        $res = $servicio->listar($request->user(), $page, $perPage);

        return response()->json($res['body'], $res['status']);
    }
}