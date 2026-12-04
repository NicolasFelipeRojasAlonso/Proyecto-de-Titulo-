<?php

namespace App\Console\Commands;

use App\Services\M01\M01RecuperacionCuentaService;
use Illuminate\Console\Command;

class M01ProcesarRecuperacionesCommand extends Command
{
    protected $signature = 'm01:procesar-recuperaciones';

    protected $description = 'Procesa solicitudes públicas M01 CP11 (correo simulado).';

    public function handle(M01RecuperacionCuentaService $recuperacion): int
    {
        $n = $recuperacion->procesarPendientes();
        $this->info("M01_RECUPERACION_PROCESADAS={$n}");

        return self::SUCCESS;
    }
}