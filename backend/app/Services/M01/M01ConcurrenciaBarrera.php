<?php

namespace App\Services\M01;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M01ConcurrenciaBarrera
{
    public static function sincronizar(string $fase): void
    {
        $dir = getenv('M01_CONCURRENCIA_BARRIER_DIR');
        if ($dir === false || $dir === '') {
            return;
        }

        $worker = getenv('M01_CONCURRENCIA_WORKER') ?: 'default';
        touch($dir.'/at_recurso_'.$worker);

        $seg = (int) (getenv('M01_BARRIER_SEG') ?: config('bienestar.m01.concurrencia_barrier_segundos', 30));
        $deadline = microtime(true) + max(5, $seg);
        while (! is_file($dir.'/at_recurso_w1') || ! is_file($dir.'/at_recurso_w2')) {
            if (microtime(true) > $deadline) {
                throw new HttpException(503, 'Barrera M01 expirada en '.$fase);
            }
            usleep(400);
        }

        self::traza($worker, $fase);
    }

    public static function traza(string $worker, string $fase): void
    {
        $dir = getenv('M01_CONCURRENCIA_BARRIER_DIR');
        if ($dir !== false && $dir !== '' && is_dir($dir)) {
            $clave = 'traza_'.preg_replace('/[^a-z0-9_]/i', '_', $worker).'_'.preg_replace('/[^a-z0-9_]/i', '_', $fase);
            file_put_contents(
                $dir.'/'.$clave,
                (string) ((int) (microtime(true) * 1_000_000)),
                LOCK_EX,
            );
        }

        if (! getenv('M01_CONCURRENCIA_TRACE') || ! Schema::hasTable('m01_concurrencia_traza')) {
            return;
        }

        DB::table('m01_concurrencia_traza')->insert([
            'worker' => substr($worker, 0, 32),
            'fase' => substr($fase, 0, 48),
            'microtime_us' => (int) (microtime(true) * 1_000_000),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}