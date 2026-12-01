<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AporteEvento;
use App\Models\PeriodoAporte;
use App\Services\Aportes\AutorizarDescargaDocumentoAporteService;
use App\Services\Aportes\DocumentoPrivadoAporteResolver;
use App\Services\Aportes\TipoDocumentoAporteDescargable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DirectorioDocumentoAporteController extends Controller
{
    public function descarga(
        Request $request,
        int $id,
        DocumentoPrivadoAporteResolver $resolver,
        AutorizarDescargaDocumentoAporteService $autorizar,
    ) {
        $user = $request->user();
        if ($user === null) {
            abort(401);
        }

        if (! $user->esDirectorio()) {
            abort(403);
        }

        $tipo = $request->query('tipo');
        if (! is_string($tipo) || ! TipoDocumentoAporteDescargable::valido($tipo)) {
            abort(404);
        }

        $descriptor = $resolver->resolver($id, $tipo);
        if ($descriptor === null) {
            abort(404);
        }

        if (! $autorizar->puedeDescargar($user, $descriptor)) {
            abort(404);
        }

        $ruta = Storage::disk('local')->path($descriptor['ruta_interna']);
        if (! is_readable($ruta)) {
            abort(404);
        }

        $periodo = PeriodoAporte::query()->find($descriptor['periodo_aporte_id']);
        AporteEvento::query()->create([
            'codigo' => 'DOCUMENTO_DESCARGADO',
            'periodo_aporte_id' => $periodo?->id,
            'importacion_descuento_id' => $descriptor['importacion']->id ?? null,
            'user_id' => $user->id,
            'detalle' => [
                'documento_id' => $id,
                'tipo' => $descriptor['tipo'],
                'periodo' => $periodo?->periodo?->format('Y-m'),
            ],
            'created_at' => now(),
        ]);

        return response()->download($ruta, $descriptor['nombre_descarga'], [
            'Content-Type' => $descriptor['mime'],
            'Cache-Control' => 'private, no-store',
        ]);
    }
}