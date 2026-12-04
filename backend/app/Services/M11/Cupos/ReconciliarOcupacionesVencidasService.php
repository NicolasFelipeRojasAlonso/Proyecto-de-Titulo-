<?php

namespace App\Services\M11\Cupos;

use App\Enums\EstadoOcupacionDirectiva;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class ReconciliarOcupacionesVencidasService
{
    public function ejecutar(?CarbonInterface $ahoraUtc = null): int
    {
        $ahoraUtc ??= now('UTC');
        $instante = $ahoraUtc->toDateTimeString();
        $cerradas = 0;

        $vencidas = DB::table('ocupaciones_directivas')
            ->whereNotNull('hasta_at')
            ->where('hasta_at', '<=', $instante)
            ->whereNotIn('estado', [EstadoOcupacionDirectiva::Cerrado->value])
            ->get();

        foreach ($vencidas as $ocupacion) {
            DB::table('ocupaciones_directivas')->where('id', $ocupacion->id)->update([
                'estado' => EstadoOcupacionDirectiva::Cerrado->value,
                'cerrado_at' => $instante,
                'motivo_cierre' => $ocupacion->motivo_cierre ?? 'Vigencia expirada (reconciliación automática)',
            ]);

            DB::table('cupos_directivos')
                ->where('numero', $ocupacion->cupo_numero)
                ->where('ocupacion_vigente_id', $ocupacion->id)
                ->update([
                    'ocupacion_vigente_id' => null,
                    'usuario_vigente_id' => null,
                    'updated_at' => now(),
                ]);

            $this->revocarDelegacionesOcupacion((int) $ocupacion->id, null, 'Vigencia expirada');
            $this->revocarRolesOcupacion((int) $ocupacion->id);
            $cerradas++;
        }

        return $cerradas;
    }

    public function revocarDelegacionesOcupacion(int $ocupacionId, ?int $actorId, string $motivo): void
    {
        DB::table('delegaciones_permiso')
            ->whereNull('revocado_at')
            ->where(function ($q) use ($ocupacionId) {
                $q->where('ocupacion_otorgante_id', $ocupacionId)
                    ->orWhere('ocupacion_destino_id', $ocupacionId);
            })
            ->update([
                'revocado_at' => now('UTC'),
                'revocado_por' => $actorId,
                'motivo_revocacion' => $motivo,
            ]);
    }

    public function revocarRolesOcupacion(int $ocupacionId): void
    {
        DB::table('usuario_rol')
            ->where('ocupacion_id', $ocupacionId)
            ->whereNull('revocado_at')
            ->update(['revocado_at' => now('UTC')]);
    }
}