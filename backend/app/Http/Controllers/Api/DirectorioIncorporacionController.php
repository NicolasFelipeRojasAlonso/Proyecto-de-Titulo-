<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\IncorporacionResource;
use App\Models\SolicitudIncorporacion;
use App\Services\Incorporacion\AprobarIncorporacionService;
use App\Services\Incorporacion\RechazarIncorporacionService;
use App\Services\M02\M02AccesoM11;
use Illuminate\Http\Request;

class DirectorioIncorporacionController extends Controller
{
    public function index(Request $request, M02AccesoM11 $acceso)
    {
        $acceso->assertListarIncorporaciones($request->user());
        $items = SolicitudIncorporacion::query()
            ->with(['cargas', 'historial', 'user'])
            ->latest()
            ->get();

        return IncorporacionResource::collection($items);
    }

    public function show(string $folio, Request $request, M02AccesoM11 $acceso)
    {
        $acceso->assertRevisarExpediente($request->user());
        $solicitud = SolicitudIncorporacion::query()
            ->where('folio', $folio)
            ->with(['cargas', 'historial', 'user.socio'])
            ->firstOrFail();
        $this->authorize('view', $solicitud);

        return new IncorporacionResource($solicitud);
    }

    public function aprobar(Request $request, string $folio, AprobarIncorporacionService $service)
    {
        $solicitud = SolicitudIncorporacion::query()->where('folio', $folio)->with('cargas', 'user')->firstOrFail();
        $this->authorize('resolver', $solicitud);
        $data = $request->validate([
            'observacion' => ['nullable', 'string', 'max:500'],
            'fecha_efectiva' => ['nullable', 'date', 'date_format:Y-m-d'],
        ]);

        try {
            $actualizada = $service->ejecutar(
                $solicitud,
                $request->user(),
                $data['observacion'] ?? null,
                $data['fecha_efectiva'] ?? null,
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return new IncorporacionResource($actualizada);
    }

    public function rechazar(Request $request, string $folio, RechazarIncorporacionService $service)
    {
        $solicitud = SolicitudIncorporacion::query()->where('folio', $folio)->firstOrFail();
        $this->authorize('resolver', $solicitud);
        $data = $request->validate(['causal' => ['required', 'string', 'min:8']]);

        try {
            $actualizada = $service->ejecutar($solicitud, $request->user(), $data['causal']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return new IncorporacionResource($actualizada);
    }
}