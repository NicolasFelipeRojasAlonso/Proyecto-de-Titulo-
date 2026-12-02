<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SolicitudResource;
use App\Services\M04\M04SaludCupoConflictoException;
use App\Services\M04\M04SaludCupoReservaService;
use App\Services\Reembolso\CrearSolicitudReembolsoService;
use App\Services\Reembolso\CupoSaludService;
use App\Services\Reembolso\PrevisualizarReembolsoSaludService;
use App\Services\Reembolso\ReglasReembolso;
use Illuminate\Http\Request;

class SocioReembolsoController extends Controller
{
    public function cupo(Request $request, CupoSaludService $cupo, M04SaludCupoReservaService $reservas)
    {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);
        $anio = (int) now()->year;
        $utilizado = $cupo->utilizadoEnAnio($socio, $anio);
        $reservado = $reservas->reservadoActivoEnAnio($socio, $anio);
        $disponible = $cupo->saldoDisponible($socio, $anio);

        return response()->json([
            'anual' => ReglasReembolso::TOPE_ANUAL_CLP,
            'utilizado' => $utilizado,
            'reservado' => $reservado,
            'disponible' => $disponible,
            'carencia_cumplida' => ReglasReembolso::cumpleCarencia($socio->fecha_ingreso),
            'fecha_ingreso' => $socio->fecha_ingreso->format('Y-m-d'),
        ]);
    }

    public function previsualizar(Request $request, PrevisualizarReembolsoSaludService $previsualizar)
    {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);

        $data = $request->validate([
            'fecha_prestacion' => ['required', 'date'],
            'monto_solicitado' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $preview = $previsualizar->ejecutar(
                $socio,
                $data['fecha_prestacion'],
                (int) $data['monto_solicitado'],
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $preview]);
    }

    public function index(Request $request)
    {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);
        $items = $socio->solicitudes()->latest()->with(['documentos', 'historial', 'socio.user'])->get();

        return SolicitudResource::collection($items);
    }

    public function store(Request $request, CrearSolicitudReembolsoService $service)
    {
        $data = $request->validate([
            'tipo_prestacion' => ['required', 'string', 'max:40'],
            'fecha_prestacion' => ['required', 'date'],
            'monto_solicitado' => ['required', 'integer', 'min:1'],
            'prevision' => ['required', 'string', 'max:20'],
            'confirmar_recorte' => ['sometimes', 'boolean'],
            'disponible_esperado_clp' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ]);

        $requeridos = ReglasReembolso::documentosRequeridos($data['tipo_prestacion']);
        $adjuntos = [];
        foreach ($requeridos as $req) {
            $key = 'documento_'.md5($req);
            if (! $request->hasFile($key)) {
                return response()->json(['message' => "Falta el archivo para: {$req}"], 422);
            }
            $adjuntos[] = ['tipo_requisito' => $req, 'archivo' => $request->file($key)];
        }

        try {
            $solicitud = $service->ejecutar(
                $request->user(),
                $data['tipo_prestacion'],
                $data['fecha_prestacion'],
                (int) $data['monto_solicitado'],
                $data['prevision'],
                $adjuntos,
                (bool) ($data['confirmar_recorte'] ?? false),
                isset($data['disponible_esperado_clp']) ? (int) $data['disponible_esperado_clp'] : null,
            );
        } catch (M04SaludCupoConflictoException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->codigo,
                'cupo' => $e->datosActualizados,
            ], 409);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return (new SolicitudResource($solicitud))->response()->setStatusCode(201);
    }
}