<?php

namespace App\Http\Controllers\Api;

use App\Enums\EstadoConciliacionAporte;
use App\Exceptions\AporteConflictoException;
use App\Http\Controllers\Controller;
use App\Models\PeriodoAporte;
use App\Services\Aportes\ConciliacionHistorialAporteService;
use App\Services\Aportes\ListadoPeriodosAporteService;
use App\Services\Aportes\ConfirmarConciliacionAporteService;
use App\Services\Aportes\ConsultaPeriodoAporteService;
use App\Services\Aportes\PrevisualizarConciliacionAporteService;
use App\Services\Aportes\RegistrarAbonoAportePeriodoService;
use App\Services\Aportes\RegistrarBaseAportePeriodoService;
use App\Services\Aportes\RegistrarRegularizacionAportePeriodoService;
use App\Support\AportesBaseOperativo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DirectorioAportesPeriodoController extends Controller
{
    public function index(Request $request, ListadoPeriodosAporteService $listado)
    {
        $this->authorize('viewAny', PeriodoAporte::class);

        $data = $request->validate([
            'periodo_desde' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'periodo_hasta' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'estado' => ['nullable', 'string', 'in:'.implode(',', array_column(EstadoConciliacionAporte::cases(), 'value'))],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        if (isset($data['periodo_desde']) && ! $this->mesCalendarioValido($data['periodo_desde'])) {
            return response()->json(['message' => 'periodo_desde no es un mes válido.'], 422);
        }
        if (isset($data['periodo_hasta']) && ! $this->mesCalendarioValido($data['periodo_hasta'])) {
            return response()->json(['message' => 'periodo_hasta no es un mes válido.'], 422);
        }
        if (isset($data['periodo_desde'], $data['periodo_hasta'])
            && $data['periodo_desde'] > $data['periodo_hasta']) {
            return response()->json(['message' => 'El rango de períodos es inválido (desde posterior a hasta).'], 422);
        }

        $estado = isset($data['estado'])
            ? EstadoConciliacionAporte::from($data['estado'])
            : null;
        $page = max(1, (int) ($data['page'] ?? 1));
        $perPage = min(max((int) ($data['per_page'] ?? 20), 1), 100);

        $paginator = $listado->listar(
            $data['periodo_desde'] ?? null,
            $data['periodo_hasta'] ?? null,
            $estado,
            $page,
            $perPage,
        );

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
        ]);
    }

    public function show(Request $request, string $mes, ConsultaPeriodoAporteService $consulta)
    {
        $periodo = $this->periodoPorMes($mes);
        $this->authorize('view', $periodo);

        return response()->json([
            'data' => $consulta->payload($periodo, $request->user()),
        ]);
    }

    public function registrarBase(Request $request, string $mes, RegistrarBaseAportePeriodoService $registrar)
    {
        $periodo = $this->periodoPorMes($mes);
        $this->authorize('registrarBase', $periodo);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        $data = $request->validate([
            'version_esperada' => ['required', 'integer', 'min:0'],
            'fuente_ref' => ['required', 'string', 'max:150'],
            'documento_id' => ['required', 'integer', 'min:1'],
        ]);

        if (! AportesBaseOperativo::fuentePermitida($data['fuente_ref'])) {
            return response()->json([
                'message' => 'La fuente de base no está habilitada en este entorno.',
            ], 403);
        }

        try {
            $resultado = $registrar->ejecutar(
                $periodo,
                $request->user(),
                (int) $data['version_esperada'],
                $data['fuente_ref'],
                (int) $data['documento_id'],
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

    public function registrarAbono(
        Request $request,
        string $mes,
        RegistrarAbonoAportePeriodoService $registrar,
    ) {
        $periodo = $this->periodoPorMes($mes);
        $this->authorize('registrarAbono', $periodo);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        $vinculo = $request->filled('movimiento_financiero_id');
        $data = $request->validate(array_merge(
            [
                'version_esperada' => ['required', 'integer', 'min:0'],
                'documento_id' => ['required', 'integer', 'min:1'],
            ],
            $vinculo
                ? ['movimiento_financiero_id' => ['required', 'integer', 'min:1']]
                : [
                    'cuenta_id' => ['required', 'integer', 'min:1'],
                    'medio' => ['required', 'string', 'max:40'],
                    'fecha_efectiva' => ['required', 'date', 'date_format:Y-m-d'],
                    'monto_clp' => ['required', 'integer', 'min:1'],
                    'referencia' => ['required', 'string', 'max:120'],
                ],
        ));

        try {
            $resultado = $registrar->ejecutar(
                $periodo,
                $request->user(),
                (int) $data['version_esperada'],
                $data,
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

    public function registrarRegularizacion(
        Request $request,
        string $mes,
        RegistrarRegularizacionAportePeriodoService $registrar,
    ) {
        $periodo = $this->periodoPorMes($mes);
        $this->authorize('registrarRegularizacion', $periodo);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        $vinculo = $request->filled('movimiento_financiero_id');
        $data = $request->validate(array_merge(
            [
                'version_esperada' => ['required', 'integer', 'min:0'],
                'socio_id' => ['required', 'integer', 'min:1'],
                'motivo' => ['required', 'string', 'max:500'],
                'documento_id' => ['required', 'integer', 'min:1'],
            ],
            $vinculo
                ? ['movimiento_financiero_id' => ['required', 'integer', 'min:1']]
                : [
                    'cuenta_id' => ['required', 'integer', 'min:1'],
                    'medio' => ['required', 'string', 'max:40'],
                    'fecha_efectiva' => ['required', 'date', 'date_format:Y-m-d'],
                    'monto_clp' => ['required', 'integer', 'min:1'],
                    'referencia' => ['required', 'string', 'max:120'],
                ],
        ));

        try {
            $resultado = $registrar->ejecutar(
                $periodo,
                $request->user(),
                (int) $data['version_esperada'],
                $data,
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

    public function previsualizarConciliacion(
        Request $request,
        string $mes,
        PrevisualizarConciliacionAporteService $previsualizar,
    ) {
        $periodo = $this->periodoPorMes($mes);
        $this->authorize('previsualizarConciliacion', $periodo);

        $data = $request->validate([
            'version_esperada' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $resultado = $previsualizar->ejecutar($periodo, (int) $data['version_esperada']);
        } catch (AporteConflictoException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->codigo,
            ], 409);
        }

        return response()->json(['data' => $resultado]);
    }

    public function historialConciliaciones(
        Request $request,
        string $mes,
        ConciliacionHistorialAporteService $historial,
    ) {
        $periodo = $this->periodoPorMes($mes);
        $this->authorize('historialConciliacion', $periodo);

        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        $paginator = $historial->listar($periodo, $page, $perPage);

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
        ]);
    }

    public function detalleConciliacion(
        Request $request,
        string $mes,
        int $version,
        ConciliacionHistorialAporteService $historial,
    ) {
        $periodo = $this->periodoPorMes($mes);
        $this->authorize('historialConciliacion', $periodo);

        if ($version < 1) {
            abort(404);
        }

        return response()->json([
            'data' => $historial->detalle($periodo, $version, $request->user()),
        ]);
    }

    public function confirmarConciliacion(
        Request $request,
        string $mes,
        ConfirmarConciliacionAporteService $confirmar,
    ) {
        $periodo = $this->periodoPorMes($mes);
        $this->authorize('confirmarConciliacion', $periodo);

        $clave = $request->header('Idempotency-Key');
        if (! is_string($clave) || trim($clave) === '') {
            return response()->json(['message' => 'Idempotency-Key es obligatoria.'], 422);
        }

        $data = $request->validate([
            'version_esperada' => ['required', 'integer', 'min:1'],
            'huella' => ['required', 'string', 'size:64'],
        ]);

        try {
            $resultado = $confirmar->ejecutar(
                $periodo,
                $request->user(),
                (int) $data['version_esperada'],
                $data['huella'],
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

    private function periodoPorMes(string $mes): PeriodoAporte
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $mes)) {
            abort(404);
        }

        $fecha = Carbon::createFromFormat('Y-m-d', $mes.'-01')->startOfDay();

        return PeriodoAporte::query()->firstOrCreate(
            ['periodo' => $fecha],
            ['version_vigente' => 0],
        );
    }

    private function mesCalendarioValido(string $mes): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $mes, $m)) {
            return false;
        }

        return checkdate((int) $m[2], 1, (int) $m[1]);
    }
}