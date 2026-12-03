<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M01\M01TransicionInventarioService;
use Illuminate\Http\JsonResponse;

class M01TransicionAccesoController extends Controller
{
    public function inventarioSintetico(M01TransicionInventarioService $inventario): JsonResponse
    {
        return response()->json($inventario->inventarioSintetico());
    }
}