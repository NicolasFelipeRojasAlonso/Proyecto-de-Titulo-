<?php

namespace App\Services\M01;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class M01TransicionInventarioService
{
    /**
     * @return array<string, mixed>
     */
    public function inventarioSintetico(): array
    {
        $tokens = DB::table('personal_access_tokens')
            ->select('name')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('name')
            ->get()
            ->mapWithKeys(fn ($fila) => [(string) $fila->name => (int) $fila->total])
            ->all();

        $sesionesWeb = Schema::hasTable('sessions')
            ? (int) DB::table('sessions')->count()
            : 0;

        return [
            'sesion_web_activas' => $sesionesWeb,
            'tokens_por_tipo' => $tokens,
            'expone_valores_token' => false,
            'modo' => [
                'sesion_web_habilitada' => (bool) config('bienestar.m01.sesion_web_habilitada', false),
                'emitir_bearer_transicion' => (bool) config('bienestar.m01.emitir_bearer_en_transicion', true),
                'cliente_legado_habilitado' => (bool) config('bienestar.m01.cliente_legado_habilitado', true),
            ],
        ];
    }
}