<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Reembolso\CupoSaludService;
use App\Services\Reembolso\ReglasReembolso;
use Illuminate\Http\Request;

class SocioCartolaController extends Controller
{
    public function index(Request $request, CupoSaludService $cupo)
    {
        $socio = $request->user()->socio;
        abort_unless($socio, 403);
        $anio = (int) $request->integer('anio', now()->year);

        $movimientos = $socio->movimientosCupo()
            ->where('anio', $anio)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($m) => [
                'fecha' => $m->created_at->format('Y-m-d'),
                'tipo' => $m->concepto,
                'medio' => $m->medio ?? '—',
                'referencia' => $m->referencia,
                'monto' => $m->monto,
                'saldo' => $m->saldo_resultante,
            ]);

        return response()->json([
            'anio' => $anio,
            'anual' => ReglasReembolso::TOPE_ANUAL_CLP,
            'utilizado' => $cupo->utilizadoEnAnio($socio, $anio),
            'disponible' => $cupo->saldoDisponible($socio, $anio),
            'movimientos' => $movimientos,
        ]);
    }
}