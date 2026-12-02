<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M15\M15BandejaAntiguedadService;
use Illuminate\Http\Request;

class DirectorioAlertasAntiguedadController extends Controller
{
    public function index(Request $request, M15BandejaAntiguedadService $servicio)
    {
        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) $request->query('per_page', 20);
        if ($perPage > 100) {
            return response()->json(['message' => 'per_page máximo 100.', 'code' => 'FILTRO_INVALIDO'], 422);
        }

        $res = $servicio->listar(
            $request->user(),
            $request->query('tipo'),
            $request->query('estado'),
            $request->query('nivel'),
            $page,
            $perPage,
        );

        return response()->json($res['body'], $res['status']);
    }
}