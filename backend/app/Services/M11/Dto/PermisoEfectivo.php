<?php

namespace App\Services\M11\Dto;

use App\Enums\AlcanceM11;

final readonly class PermisoEfectivo
{
    public function __construct(
        public string $codigo,
        public AlcanceM11 $alcance,
        public string $origen,
    ) {}
}