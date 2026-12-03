<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M01\M01EnlaceAccesoService;
use App\Services\M01\M01RecuperacionAsistidaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class M01AuthRecuperacionAsistidaController extends Controller
{
    public function previsualizar(Request $request, M01RecuperacionAsistidaService $servicio)
    {
        $data = $request->validate(['token' => ['required', 'string', 'min:32']]);

        try {
            $info = $servicio->previsualizar($data['token'], $this->relojPrueba($request));
        } catch (ValidationException $e) {
            throw $e;
        }

        return response()->json([
            'proposito' => M01EnlaceAccesoService::PROPOSITO_RECUPERACION_ASISTIDA,
            'contacto_enmascarado' => $info['contacto_enmascarado'],
            'folio' => $info['caso']?->folio,
        ]);
    }

    public function confirmar(Request $request, M01RecuperacionAsistidaService $servicio)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:32'],
            'password' => ['required', 'string', 'min:8'],
            'password_confirmation' => ['required', 'string', 'min:8'],
        ]);

        $servicio->confirmar(
            $data['token'],
            $data['password'],
            $data['password_confirmation'],
            $this->relojPrueba($request),
            $request->ip() ?? '0.0.0.0',
        );

        return response()->noContent();
    }

    private function relojPrueba(Request $request): ?Carbon
    {
        $hdr = $request->header('X-M01-Reloj-Prueba');
        if ($hdr === null || $hdr === '') {
            return null;
        }

        return Carbon::parse($hdr, 'UTC');
    }
}