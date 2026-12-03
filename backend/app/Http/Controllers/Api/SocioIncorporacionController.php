<?php

namespace App\Http\Controllers\Api;

use App\Enums\EstadoIncorporacion;
use App\Http\Controllers\Controller;
use App\Http\Resources\IncorporacionResource;
use App\Models\SolicitudIncorporacion;
use App\Services\Incorporacion\CrearSolicitudIncorporacionService;
use App\Services\Incorporacion\ReglasIncorporacion;
use Illuminate\Http\Request;

class SocioIncorporacionController extends Controller
{
    public function show(Request $request)
    {
        $solicitud = SolicitudIncorporacion::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->with(['cargas', 'historial', 'user.socio'])
            ->first();

        return response()->json([
            'solicitud' => $solicitud ? new IncorporacionResource($solicitud) : null,
            'puede_solicitar' => ! $request->user()->socio
                && ! SolicitudIncorporacion::query()
                    ->where('user_id', $request->user()->id)
                    ->whereIn('estado', [EstadoIncorporacion::Pendiente, EstadoIncorporacion::Aprobada])
                    ->exists(),
            'advertencia_periodo' => ReglasIncorporacion::advertenciaPeriodo(),
        ]);
    }

    public function store(Request $request, CrearSolicitudIncorporacionService $service)
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:120'],
            'run' => ['required', 'string', 'max:20'],
            'grado' => ['required', 'string', 'min:2', 'max:80'],
            'calidad_contractual' => ['required', 'string', 'in:planta,contrata'],
            'acepta_descuento_4' => ['required', 'boolean'],
            'cargas' => ['present', 'array'],
            'cargas.*.nombre' => ['required', 'string', 'min:3', 'max:120'],
            'cargas.*.run' => ['required', 'string', 'max:20'],
        ]);

        try {
            $resultado = $service->ejecutar(
                $request->user(),
                $data['nombre'],
                $data['run'],
                $data['grado'],
                $data['calidad_contractual'],
                (bool) $data['acepta_descuento_4'],
                $data['cargas'] ?? [],
                $request->header('Idempotency-Key'),
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }

        $status = $resultado['idempotente'] ? 200 : 201;

        return (new IncorporacionResource($resultado['solicitud']))
            ->additional(['meta' => ['idempotente' => $resultado['idempotente']]])
            ->response()
            ->setStatusCode($status);
    }
}