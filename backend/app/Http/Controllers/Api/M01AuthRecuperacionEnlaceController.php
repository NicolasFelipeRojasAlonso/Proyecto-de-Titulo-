<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\M01\M01EnlaceAccesoService;
use App\Services\M01\M01RecuperacionCuentaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class M01AuthRecuperacionEnlaceController extends Controller
{
    public function solicitar(Request $request, M01RecuperacionCuentaService $recuperacion)
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:191']]);
        $resultado = $recuperacion->solicitarPublica($data['email'], $request->ip() ?? '0.0.0.0');
        if (config('bienestar.m01.recuperacion_procesar_inline', true)) {
            $recuperacion->procesarPendientes();
        }

        return response()->json([
            'mensaje' => 'Si el correo corresponde a una cuenta habilitada, recibirás instrucciones para recuperar el acceso.',
            'correlacion' => $resultado['correlacion'],
        ], 202);
    }

    public function previsualizar(Request $request, M01EnlaceAccesoService $enlaces)
    {
        $data = $request->validate(['token' => ['required', 'string', 'min:32']]);
        $reloj = $this->relojPrueba($request);

        try {
            $info = $enlaces->previsualizar(
                $data['token'],
                M01EnlaceAccesoService::PROPOSITO_RECUPERACION,
                $reloj,
            );
        } catch (ValidationException $e) {
            throw $e;
        }

        return response()->json([
            'proposito' => M01EnlaceAccesoService::PROPOSITO_RECUPERACION,
            'email_enmascarado' => $this->enmascararEmail($info['user']->email),
        ]);
    }

    public function confirmar(Request $request, M01RecuperacionCuentaService $recuperacion)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:32'],
            'password' => ['required', 'string', 'min:8'],
            'password_confirmation' => ['required', 'string', 'min:8'],
        ]);

        $recuperacion->confirmar(
            $data['token'],
            $data['password'],
            $data['password_confirmation'],
            $this->relojPrueba($request),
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

    private function relojPrueba(Request $request): ?Carbon
    {
        $hdr = $request->header('X-M01-Reloj-Prueba');
        if ($hdr === null || $hdr === '') {
            return null;
        }

        return Carbon::parse($hdr, 'UTC');
    }
}