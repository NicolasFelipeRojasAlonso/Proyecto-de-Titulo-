<?php

namespace App\Jobs;

use App\Services\M15\M15ProyeccionNotificacionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProyectarM15NotificacionJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $eventoId,
    ) {}

    public function handle(M15ProyeccionNotificacionService $proyeccion): void
    {
        $proyeccion->procesarEvento($this->eventoId);
    }
}