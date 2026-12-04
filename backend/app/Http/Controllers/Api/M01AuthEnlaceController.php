<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M01\M01ActivacionCuentaService;
use App\Services\M01\M01EnlaceAccesoService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class M01AuthEnlaceController extends Controller
{
    public function previsualizarActivacion(Request $request, M01EnlaceAccesoService $enlaces)
    {
        $data = $request->validate(['token' => ['required', 'string', 'min:32']]);

        try {
            $info = $enlaces->previsualizar(
                $data['token'],
                M01EnlaceAccesoService::PROPOSITO_ACTIVACION,
            );
        } catch (ValidationException $e) {
            throw $e;
        }

        return response()->json([
            'proposito' => M01EnlaceAccesoService::PROPOSITO_ACTIVACION,
            'email_enmascarado' => $this->enmascararEmail($info['user']->email),
            'nombre' => $info['user']->name,
        ]);
    }

    public function confirmarActivacion(Request $request, M01ActivacionCuentaService $activacion)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:32'],
            'password' => ['required', 'string', 'min:8'],
            'password_confirmation' => ['required', 'string', 'min:8'],
        ]);

        $activacion->confirmar(
            $data['token'],
            $data['password'],
            $data['password_confirmation'],
            null,
            $request->ip() ?? '0.0.0.0',
        );

        return response()->noContent();
    }

    private function enmascararEmail(string $email): string
    {
        $partes = explode('@', $email);
        if (count($partes) !== 2) {
            return '***';
        }
        $local = $partes[0];
        $dominio = $partes[1];
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible.'***@'.$dominio;
    }
}