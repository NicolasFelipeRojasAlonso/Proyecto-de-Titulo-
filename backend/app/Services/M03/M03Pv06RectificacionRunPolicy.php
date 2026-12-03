<?php

namespace App\Services\M03;

use Illuminate\Support\Facades\Config;

final class M03Pv06RectificacionRunPolicy
{
    public function sinteticoHabilitado(): bool
    {
        return (bool) Config::get('bienestar.m03.pv06_rectificacion_run_sintetica', false);
    }
}