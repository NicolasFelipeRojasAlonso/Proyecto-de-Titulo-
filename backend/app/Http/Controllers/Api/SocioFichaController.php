<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M02\M02SocioPortalConsultaService;
use Illuminate\Http\Request;

class SocioFichaController extends Controller
{
    public function ficha(Request $request, M02SocioPortalConsultaService $consulta)
    {
        return response()->json(['data' => $consulta->fichaPropia($request->user())]);
    }

    public function comprobanteIncorporacion(string $folio, Request $request, M02SocioPortalConsultaService $consulta)
    {
        return response()->json([
            'data' => $consulta->comprobanteIncorporacion($request->user(), $folio),
        ]);
    }
}