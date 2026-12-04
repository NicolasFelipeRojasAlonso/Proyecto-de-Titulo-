<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SocioDirectorioResource;
use App\Exceptions\M11ConflictoException;
use App\Models\Socio;
use App\Services\M02\M02AccesoM11;
use App\Services\M02\M02ConsultaAfiliacionService;
use App\Services\M02\M02ConsultaEntregaRrhhService;
use App\Services\M02\M02EntregaRrhhService;
use App\Services\M02\M02ReingresoSocioService;
use Illuminate\Http\Request;

class DirectorioSocioController extends Controller
{
    public function index(Request $request, M02AccesoM11 $acceso)
    {
        $acceso->assertConsultarFicha($request->user());
        $this->authorize('viewAny', Socio::class);

        $q = trim((string) $request->query('q', ''));

        $socios = Socio::query()
            ->with('user')
            ->withCount('cargasFamiliares')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('run', 'like', $like)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like));
                });
            })
            ->orderByDesc('fecha_ingreso')
            ->get();

        return SocioDirectorioResource::collection($socios);
    }

    public function show(int $id, Request $request, M02AccesoM11 $acceso)
    {
        $acceso->assertConsultarFicha($request->user());
        $socio = Socio::query()
            ->with(['user', 'cargasFamiliares'])
            ->withCount('cargasFamiliares')
            ->findOrFail($id);

        $this->authorize('view', $socio);

        return (new SocioDirectorioResource($socio))->additional(['meta' => []]);
    }

    public function consultarAfiliacionVigencia(int $id, Request $request, M02ConsultaAfiliacionService $consulta, M02AccesoM11 $acceso)
    {
        $acceso->assertConsultarFicha($request->user());
        $socio = Socio::query()->findOrFail($id);
        $this->authorize('view', $socio);
        $fecha = $request->query('fecha');
        if (! is_string($fecha) || $fecha === '') {
            return response()->json(['message' => 'Parámetro fecha obligatorio.'], 422);
        }

        return response()->json(['data' => $consulta->vigenciaEnFecha($socio, $fecha)]);
    }

    public function reingreso(int $id, Request $request, M02ReingresoSocioService $reingreso)
    {
        $socio = Socio::query()->with('user')->findOrFail($id);
        $this->authorize('reingresar', $socio);

        $validated = $request->validate([
            'run_cotejo' => 'required|string',
            'user_id_cotejo' => 'required|integer',
            'fecha_efectiva' => 'required|date',
            'resolucion_ref' => 'required|string|min:4|max:128',
            'confirmacion_resolucion' => 'required|boolean',
        ]);

        $idempotencyKey = (string) $request->header('Idempotency-Key', '');

        try {
            $resultado = $reingreso->ejecutar(
                $request->user(),
                $socio,
                $validated['run_cotejo'],
                (int) $validated['user_id_cotejo'],
                $validated['fecha_efectiva'],
                $validated['resolucion_ref'],
                (bool) $validated['confirmacion_resolucion'],
                $idempotencyKey,
            );
        } catch (M11ConflictoException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'codigo' => $e->codigo,
            ], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function entregaRrhhEnviar(int $id, Request $request, M02EntregaRrhhService $entrega)
    {
        $socio = Socio::query()->findOrFail($id);
        $this->authorize('entregarRrhh', $socio);

        $validated = $request->validate([
            'intervalo_vigencia_id' => 'nullable|integer',
            'vigencia_version' => 'nullable|integer|min:1',
        ]);

        $idempotencyKey = (string) $request->header('Idempotency-Key', '');

        try {
            $resultado = $entrega->enviar(
                $request->user(),
                $socio,
                $validated['intervalo_vigencia_id'] ?? null,
                isset($validated['vigencia_version']) ? (int) $validated['vigencia_version'] : null,
                $idempotencyKey,
            );
        } catch (M11ConflictoException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'codigo' => $e->codigo,
            ], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function entregaRrhhConfirmar(int $id, int $entregaId, Request $request, M02EntregaRrhhService $entrega)
    {
        $socio = Socio::query()->findOrFail($id);
        $this->authorize('entregarRrhh', $socio);

        $validated = $request->validate([
            'acuse_ref' => 'required|string|min:4|max:128',
        ]);

        $idempotencyKey = (string) $request->header('Idempotency-Key', '');

        try {
            $resultado = $entrega->confirmarAcuse(
                $request->user(),
                $socio,
                $entregaId,
                $validated['acuse_ref'],
                $idempotencyKey,
            );
        } catch (M11ConflictoException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'codigo' => $e->codigo,
            ], 409);
        }

        return response()->json($resultado['body'], $resultado['status']);
    }

    public function consultarEntregaRrhh(
        int $id,
        int $entregaId,
        Request $request,
        M02AccesoM11 $acceso,
        M02ConsultaEntregaRrhhService $consulta,
    ) {
        $acceso->assertConsultarEntregaRrhh($request->user());
        $socio = Socio::query()->findOrFail($id);

        return response()->json([
            'data' => $consulta->consultar($request->user(), $socio, $entregaId),
        ]);
    }
}