<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\M01\M01ProvisionCuentaService;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DirectorioSeguridadCuentasController extends Controller
{
    private const PERMISO_ALTA = 'seguridad.cuenta.alta';

    private const PERMISO_INVITAR = 'seguridad.cuenta.invitar';

    public function store(Request $request, M01ProvisionCuentaService $provision, ResolverCapacidadesEfectivas $capacidades)
    {
        $this->exigirPermiso($request, $capacidades, self::PERMISO_ALTA);

        $data = $request->validate([
            'email' => ['required', 'email'],
            'nombre' => ['required', 'string', 'min:3', 'max:120'],
            'referencia_verificacion' => ['required', 'string', 'max:80'],
        ]);

        try {
            $resultado = $provision->crearInvitada(
                $data['email'],
                $data['nombre'],
                $data['referencia_verificacion'],
                $request->user(),
            );
        } catch (ValidationException $e) {
            throw $e;
        }

        return response()->json([
            'id' => $resultado['user']->id,
            'email' => $resultado['user']->email,
            'estado' => $resultado['user']->m01_estado_cuenta,
        ], 201);
    }

    public function reemitirInvitacion(
        Request $request,
        int $id,
        M01ProvisionCuentaService $provision,
        ResolverCapacidadesEfectivas $capacidades,
    ) {
        $this->exigirPermiso($request, $capacidades, self::PERMISO_INVITAR);

        $data = $request->validate([
            'motivo_codigo' => ['required', 'string', 'max:80'],
            'version_control' => ['nullable', 'integer', 'min:1'],
        ]);

        $cuenta = User::query()->whereKey($id)->firstOrFail();

        $provision->reemitirInvitacion(
            $cuenta,
            $request->user(),
            $data['version_control'] ?? null,
            $data['motivo_codigo'],
        );

        return response()->json(['estado' => 'PROCESANDO'], 202);
    }

    private function exigirPermiso(Request $request, ResolverCapacidadesEfectivas $capacidades, string $codigo): void
    {
        if (! $capacidades->resolver($request->user())->tieneCodigo($codigo)) {
            abort(403, 'Permiso insuficiente.');
        }
    }
}