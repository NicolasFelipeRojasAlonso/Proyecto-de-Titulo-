<?php

namespace App\Http\Controllers\Api;

use App\Enums\AlcanceM11;
use App\Http\Controllers\Controller;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\Cupos\ConsultaUsuariosSeguridadService;
use App\Services\M11\Usuarios\ConsultaFichaUsuarioSeguridadService;
use App\Services\M11\Usuarios\ConsultaHistorialUsuarioSeguridadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirectorioSeguridadUsuariosController extends Controller
{
    private const PERMISO_CONSULTAR = 'seguridad.usuario.consultar';

    public function __construct(
        private readonly ConsultaUsuariosSeguridadService $consulta,
        private readonly ConsultaFichaUsuarioSeguridadService $ficha,
        private readonly ConsultaHistorialUsuarioSeguridadService $historial,
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    public function index(Request $request)
    {
        if (! $this->autorizacion->autorizar($request->user(), self::PERMISO_CONSULTAR, AlcanceM11::Global)) {
            abort(403);
        }

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = $this->consulta->buscar(
            (string) ($data['q'] ?? ''),
            (int) ($data['page'] ?? 1),
            (int) ($data['per_page'] ?? 20),
        );

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (\App\Models\User $u) => [
                'id' => $u->id,
                'nombre' => $u->name,
                'email' => $u->email,
            ])->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'links' => [
                'next' => $paginator->nextPageUrl(),
                'prev' => $paginator->previousPageUrl(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json($this->ficha->ficha($request->user(), $id));
    }

    public function historial(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json($this->historial->historial(
            $request->user(),
            $id,
            (int) ($data['page'] ?? 1),
            (int) ($data['per_page'] ?? 20),
        ));
    }
}