<?php

namespace App\Console\Commands;

use App\Services\M15\Correo\M15CorreoEntregaService;
use Illuminate\Console\Command;

class M15ProcesarEntregasCorreoCommand extends Command
{
    protected $signature = 'm15:procesar-entregas-correo';

    protected $description = 'Procesa entregas de correo de prueba M15 (transporte simulado).';

    public function handle(M15CorreoEntregaService $correo): int
    {
        $n = $correo->procesarPendientes();
        $this->info('M15_CORREO_OK procesadas='.$n);

        return self::SUCCESS;
    }
}