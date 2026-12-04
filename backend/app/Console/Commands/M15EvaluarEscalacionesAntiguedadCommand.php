<?php

namespace App\Console\Commands;

use App\Services\M15\M15EscalacionTareaRecuperableService;
use Illuminate\Console\Command;

class M15EvaluarEscalacionesAntiguedadCommand extends Command
{
    protected $signature = 'm15:evaluar-escalaciones-antiguedad';

    protected $description = 'Tarea recuperable: evalúa antigüedad RF-20 y proyecta avisos de escalación al portal del directorio.';

    public function handle(M15EscalacionTareaRecuperableService $tarea): int
    {
        $res = $tarea->ejecutarConLease();
        if (! $res['procesado']) {
            $this->info('M15_ESCALACION_SKIP lease_vigente');

            return self::SUCCESS;
        }
        $this->info('M15_ESCALACION_OK emitidas='.$res['emitidas']);

        return self::SUCCESS;
    }
}