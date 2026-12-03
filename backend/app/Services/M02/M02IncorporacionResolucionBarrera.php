<?php

namespace App\Services\M02;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Barrera de prueba INC-10 (dos procesos, mismo folio). */
final class M02IncorporacionResolucionBarrera
{
    public static function sincronizarAntesLock(): void
    {
        $dir = getenv('M02_INC10_BARRIER_DIR');
        if ($dir === false || $dir === '' || ! is_dir($dir)) {
            return;
        }

        $worker = getenv('M02_INC10_WORKER') ?: 'default';
        touch($dir.'/at_lock_'.$worker);
        file_put_contents(
            $dir.'/traza_'.preg_replace('/[^a-z0-9_]/i', '_', $worker).'_antes_lock',
            (string) ((int) (microtime(true) * 1_000_000)),
            LOCK_EX,
        );

        $deadline = microtime(true) + (int) (getenv('M02_INC10_BARRIER_SEG') ?: 45);
        while (! is_file($dir.'/at_lock_w1') || ! is_file($dir.'/at_lock_w2')) {
            if (microtime(true) > $deadline) {
                throw new HttpException(503, 'Barrera INC-10 expirada');
            }
            usleep(200);
        }
    }
}