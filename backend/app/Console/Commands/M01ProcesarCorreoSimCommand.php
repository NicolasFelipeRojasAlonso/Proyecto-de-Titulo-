<?php

namespace App\Console\Commands;

use App\Services\M01\M01CorreoEntregaService;
use Illuminate\Console\Command;

class M01ProcesarCorreoSimCommand extends Command
{
    protected $signature = 'm01:procesar-correo-sim';

    protected $description = 'Procesa entregas de correo simulado M01 (CP15).';

    public function handle(M01CorreoEntregaService $correo): int
    {
        $n = $correo->procesarPendientes();
        $this->info("M01_CORREO_SIM_PROCESADAS={$n}");

        return self::SUCCESS;
    }
}