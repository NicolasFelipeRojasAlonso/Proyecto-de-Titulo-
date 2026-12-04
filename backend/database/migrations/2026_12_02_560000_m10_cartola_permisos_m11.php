<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $ahora = now();
        $permisos = [
            ['cartola.cartola.consultar', 'Consultar cartola individual de socio', 'DOMINIO', json_encode(['ASIGNADO', 'COMITE'])],
            ['cartola.movimiento.consultar', 'Consultar movimiento de cartola', 'DOMINIO', json_encode(['ASIGNADO', 'COMITE'])],
            ['cartola.recepcion.consultar', 'Consultar recepción de pago en cartola', 'DOMINIO', json_encode(['ASIGNADO', 'COMITE'])],
            ['cartola.colilla.descargar', 'Descargar colilla de pago desde cartola', 'DOMINIO', json_encode(['ASIGNADO', 'COMITE'])],
        ];

        foreach ($permisos as [$codigo, $nombre, $contexto, $alcances]) {
            if (DB::table('permisos')->where('codigo', $codigo)->exists()) {
                continue;
            }
            DB::table('permisos')->insert([
                'codigo' => $codigo,
                'nombre' => $nombre,
                'descripcion' => null,
                'contexto' => $contexto,
                'reservado' => false,
                'delegable' => true,
                'alcances_admisibles' => $alcances,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('permisos')->whereIn('codigo', [
            'cartola.cartola.consultar',
            'cartola.movimiento.consultar',
            'cartola.recepcion.consultar',
            'cartola.colilla.descargar',
        ])->delete();
    }
};