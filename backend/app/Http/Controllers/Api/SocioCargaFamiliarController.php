<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class SocioCargaFamiliarController extends Controller
{
    public function index(Request $request)
    {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);

        return response()->json([
            'cargas' => $socio->cargasFamiliares()->orderBy('nombre')->get()->map(fn ($c) => [
                'id' => (int) $c->id,
                'nombre' => $c->nombre,
                'run' => $c->run,
                'estado' => $c->estado,
            ]),
        ]);
    }
}