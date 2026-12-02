<?php

namespace App\Console\Commands;

use App\Jobs\ProyectarM15NotificacionJob;
use App\Services\M15\M15ProyeccionNotificacionService;
use Illuminate\Console\Command;

class M15RecuperarEventosPendientesCommand extends Command
{
    protected $signature = 'm15:recuperar-eventos-pendientes {--sync : Proyectar en proceso sin cola}';

    protected $description = 'Recupera eventos M15 pendientes o con lease vencido (M15 pp. 9, 19).';

    public function handle(M15ProyeccionNotificacionService $proyeccion): int
    {
        $ids = $proyeccion->listarEventosRecuperables();
        $n = 0;
        foreach ($ids as $eventoId) {
            if ($this->option('sync')) {
                $proyeccion->procesarEvento($eventoId);
            } else {
                ProyectarM15NotificacionJob::dispatch($eventoId);
            }
            $n++;
        }
        $this->info('M15_RECOVERY_OK eventos='.$n);

        return self::SUCCESS;
    }
}