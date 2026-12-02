<?php

namespace App\Services\M03;

use Illuminate\Support\Facades\Config;

final class M03Pv02RunCrucePolicy
{
    public function sinteticoHabilitado(): bool
    {
        return (bool) Config::get('bienestar.m03.pv02_run_cruce_sintetico', false);
    }

    public function politicaRunValidada(): bool
    {
        return (bool) Config::get('bienestar.m03.pv02_politica_run_validada', false);
    }
}