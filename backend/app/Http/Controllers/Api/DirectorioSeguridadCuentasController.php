<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Exceptions\M11ConflictoException;
use App\Models\M01RecuperacionAsistidaCaso;
use App\Services\M01\M01ProvisionCuentaService;
use App\Services\M01\M01RecuperacionAsistidaService;
use App\Services\M11\ResolverCapacidadesEfectivas;
use Illuminate\Http\JsonResponse;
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

    public function abrirRecuperacionAsistida(
        Request $request,
        int $id,
        M01RecuperacionAsistidaService $recuperacionAsistida,
    ): JsonResponse {
        $data = $request->validate([
            'version_control' => ['required', 'integer', 'min:1'],
            'evidencia_id' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:500'],
        ]);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        $titular = User::query()->whereKey($id)->firstOrFail();

        try {
            $resultado = $recuperacionAsistida->abrirCaso(
                $request->user(),
                $titular,
                (int) $data['version_control'],
                (int) $data['evidencia_id'],
                (string) $data['motivo'],
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function resolverRecuperacionAsistida(
        Request $request,
        int $id,
        int $casoId,
        M01RecuperacionAsistidaService $recuperacionAsistida,
    ): JsonResponse {
        $data = $request->validate([
            'version_control' => ['required', 'integer', 'min:1'],
            'contacto_email' => ['required', 'email', 'max:191'],
        ]);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        User::query()->whereKey($id)->firstOrFail();
        $caso = M01RecuperacionAsistidaCaso::query()
            ->whereKey($casoId)
            ->where('titular_user_id', $id)
            ->firstOrFail();

        try {
            $resultado = $recuperacionAsistida->resolverCaso(
                $request->user(),
                $caso,
                (int) $data['version_control'],
                (string) $data['contacto_email'],
                $clave,
            );
        } catch (M11ConflictoException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->codigo], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    private function exigirPermiso(Request $request, ResolverCapacidadesEfectivas $capacidades, string $codigo): void
    {
        if (! $capacidades->resolver($request->user())->tieneCodigo($codigo)) {
            abort(403, 'Permiso insuficiente.');
        }
    }
}