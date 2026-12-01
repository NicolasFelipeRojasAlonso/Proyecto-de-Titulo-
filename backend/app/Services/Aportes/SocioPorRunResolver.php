<?php

namespace App\Services\Aportes;

use App\Models\Socio;
use App\Support\RunChileno;

final class SocioPorRunResolver
{
    /** @var array<string, int> */
    private array $mapa = [];

    public function __construct()
    {
        $this->mapa = Socio::query()
            ->get(['id', 'run'])
            ->mapWithKeys(fn (Socio $s) => [RunChileno::normalizar($s->run) => $s->id])
            ->all();
    }

    public function socioIdPorRun(string $runNormalizado): ?int
    {
        return $this->mapa[$runNormalizado] ?? null;
    }

    /** @return array<string, int> */
    public function mapaPorRun(): array
    {
        return $this->mapa;
    }
}