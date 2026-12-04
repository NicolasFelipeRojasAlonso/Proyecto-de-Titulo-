<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ImportacionDescuento;
use App\Exceptions\AporteConflictoException;
use App\Services\Aportes\CargarImportacionNominaService;
use App\Services\Aportes\ConfirmarImportacionNominaService;
use App\Services\Aportes\DescartarImportacionNominaService;
use App\Services\Aportes\ValidarImportacionNominaService;
use App\Support\AportesOperativo;
use Illuminate\Http\Request;

class DirectorioAportesImportacionController extends Controller
{
    public function store(Request $request, CargarImportacionNominaService $cargar)
    {
        $this->authorize('crear', ImportacionDescuento::class);

        $data = $request->validate([
            'periodo' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'perfil_codigo' => ['required', 'string', 'max:64'],
            'perfil_version' => ['required', 'integer', 'min:1'],
            'archivo' => ['required', 'file', 'mimes:xlsx', 'max:5120'],
        ]);

        if (! AportesOperativo::perfilPermitido($data['perfil_codigo'])) {
            return response()->json([
                'message' => 'El perfil de nómina no está habilitado en este entorno.',
            ], 403);
        }

        try {
            $importacion = $cargar->ejecutar(
                $request->user(),
                $data['periodo'],
                $data['perfil_codigo'],
                (int) $data['perfil_version'],
                $data['archivo'],
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => $this->resumenImportacion($importacion),
        ], 201);
    }

    public function validar(Request $request, int $id, ValidarImportacionNominaService $validar)
    {
        $importacion = ImportacionDescuento::query()->with('periodoAporte')->findOrFail($id);
        $this->authorize('validar', $importacion);

        try {
            $actualizada = $validar->ejecutar($importacion, $request->user());
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => $this->resumenImportacion($actualizada),
        ]);
    }

    public function confirmar(Request $request, int $id, ConfirmarImportacionNominaService $confirmar)
    {
        $importacion = ImportacionDescuento::query()->with('periodoAporte')->findOrFail($id);
        $this->authorize('confirmar', $importacion);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        $data = $request->validate([
            'version_esperada' => ['required', 'integer', 'min:0'],
            'reemplaza_importacion_id' => ['nullable', 'integer', 'min:1'],
            'motivo' => ['required_with:reemplaza_importacion_id', 'string', 'max:500'],
        ]);

        if (isset($data['reemplaza_importacion_id'])) {
            $this->authorize('sustituir', $importacion);
        }

        try {
            $resultado = $confirmar->ejecutar(
                $importacion,
                $request->user(),
                (int) $data['version_esperada'],
                trim($clave),
                isset($data['reemplaza_importacion_id']) ? (int) $data['reemplaza_importacion_id'] : null,
                $data['motivo'] ?? null,
            );
        } catch (AporteConflictoException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->codigo,
            ], 409);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $resultado['data']], $resultado['status']);
    }

    public function descartar(
        Request $request,
        int $id,
        DescartarImportacionNominaService $descartar,
    ) {
        $importacion = ImportacionDescuento::query()->with('periodoAporte')->findOrFail($id);
        $this->authorize('descartar', $importacion);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        $data = $request->validate([
            'motivo' => ['required', 'string', 'max:500'],
        ]);

        try {
            $resultado = $descartar->ejecutar(
                $importacion,
                $request->user(),
                $data['motivo'],
                trim($clave),
            );
        } catch (AporteConflictoException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->codigo,
            ], 409);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $resultado['data']], $resultado['status']);
    }

    public function show(Request $request, int $id)
    {
        $importacion = ImportacionDescuento::query()->with('periodoAporte')->findOrFail($id);
        $this->authorize('view', $importacion);

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);

        $filas = $importacion->filas()
            ->orderBy('numero_fila')
            ->paginate($perPage);

        return response()->json([
            'data' => array_merge($this->resumenImportacion($importacion), [
                'filas' => [
                    'data' => $filas->getCollection()->map(fn ($fila) => [
                        'id' => $fila->id,
                        'hoja' => $fila->hoja,
                        'numero_fila' => $fila->numero_fila,
                        'codigo_movimiento' => $fila->codigo_movimiento,
                        'nombre' => $fila->nombre,
                        'apellido' => $fila->apellido,
                        'run' => $fila->run_texto,
                        'monto_clp' => $fila->monto_clp,
                        'fecha_pago' => $fila->fecha_pago?->toDateString(),
                        'estado_fila' => $fila->estado_fila->value,
                        'socio_id' => $fila->socio_id,
                        'incidencias' => $fila->incidencias ?? [],
                    ]),
                    'meta' => [
                        'current_page' => $filas->currentPage(),
                        'per_page' => $filas->perPage(),
                        'total' => $filas->total(),
                        'last_page' => $filas->lastPage(),
                    ],
                ],
            ]),
        ]);
    }

  /** @return array<string, mixed> */
    private function resumenImportacion(ImportacionDescuento $importacion): array
    {
        $importacion->loadMissing('periodoAporte');

        $periodo = $importacion->periodoAporte?->periodo?->format('Y-m') ?? null;

        return [
            'id' => $importacion->id,
            'periodo' => $periodo,
            'estado' => $importacion->estado->value,
            'perfil_codigo' => $importacion->perfil_codigo,
            'perfil_version' => $importacion->perfil_version,
            'nombre_original' => $importacion->nombre_original,
            'sha256_archivo' => $importacion->sha256_archivo,
            'conteos' => $importacion->contadores ?? [
                'total' => 0,
                'validas' => 0,
                'excluidas' => 0,
                'errores' => 0,
                'bloqueantes' => 0,
            ],
            'totales' => [
                'monto_clp' => $importacion->total_monto_clp,
            ],
            'validada_at' => $importacion->validada_at?->toIso8601String(),
            'confirmado_at' => $importacion->confirmado_at?->toIso8601String(),
            'periodo_version_vigente' => $importacion->periodoAporte?->version_vigente ?? 0,
            'motivo_descarte' => $importacion->motivo_descarte,
            'descartado_at' => $importacion->descartado_at?->toIso8601String(),
            'reemplaza_importacion_id' => $importacion->reemplaza_importacion_id,
            'motivo_reemplazo' => $importacion->motivo_reemplazo,
            'etiqueta_estado' => $this->etiquetaEstadoImportacion($importacion),
        ];
    }

    private function etiquetaEstadoImportacion(ImportacionDescuento $importacion): string
    {
        if ($importacion->estado === \App\Enums\EstadoImportacionDescuento::Descartada) {
            return 'DESCARTADA';
        }
        if ($importacion->estado === \App\Enums\EstadoImportacionDescuento::Confirmada
            && ImportacionDescuento::query()->where('reemplaza_importacion_id', $importacion->id)->exists()) {
            return 'Sustituida';
        }

        return $importacion->estado->value;
    }
}