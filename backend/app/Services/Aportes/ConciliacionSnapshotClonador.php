<?php

namespace App\Services\Aportes;

use App\Models\ConciliacionAporte;
use Illuminate\Support\Facades\DB;

final class ConciliacionSnapshotClonador
{
    public static function copiarEnlacesFinancieros(ConciliacionAporte $origen, ConciliacionAporte $destino): void
    {
        $abonosPrevios = DB::table('conciliacion_abonos')
            ->where('conciliacion_aporte_id', $origen->id)
            ->pluck('abono_aporte_id');
        foreach ($abonosPrevios as $abonoId) {
            DB::table('conciliacion_abonos')->insert([
                'conciliacion_aporte_id' => $destino->id,
                'abono_aporte_id' => $abonoId,
            ]);
        }

        $regularizacionesPrevias = DB::table('conciliacion_regularizaciones')
            ->where('conciliacion_aporte_id', $origen->id)
            ->pluck('regularizacion_aporte_id');
        foreach ($regularizacionesPrevias as $regId) {
            DB::table('conciliacion_regularizaciones')->insert([
                'conciliacion_aporte_id' => $destino->id,
                'regularizacion_aporte_id' => $regId,
            ]);
        }
    }
}