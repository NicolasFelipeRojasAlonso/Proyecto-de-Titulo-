<?php

namespace App\Services\M03;

final class M03Pv01VigenciaSinteticaPolicy
{
    public function habilitada(): bool
    {
        return (bool) config('bienestar.m03.pv01_vigencia_sintetica', false);
    }
}