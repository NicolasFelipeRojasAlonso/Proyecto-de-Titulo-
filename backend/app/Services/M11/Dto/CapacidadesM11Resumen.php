<?php

namespace App\Services\M11\Dto;

use App\Enums\AlcanceM11;

final readonly class CapacidadesM11Resumen
{
    /**
     * @param  list<PermisoEfectivo>  $permisos
     */
    public function __construct(
        public ?int $politica_version,
        public ?int $ocupacion_id,
        public ?int $cupo_numero,
        public array $permisos,
    ) {}

    public function tieneCodigo(string $codigo): bool
    {
        foreach ($this->permisos as $permiso) {
            if ($permiso->codigo === $codigo) {
                return true;
            }
        }

        return false;
    }

    public function mejorAlcance(string $codigo): ?AlcanceM11
    {
        $mejor = null;
        foreach ($this->permisos as $permiso) {
            if ($permiso->codigo !== $codigo) {
                continue;
            }
            if ($mejor === null || $permiso->alcance->peso() > $mejor->peso()) {
                $mejor = $permiso->alcance;
            }
        }

        return $mejor;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'politica_version' => $this->politica_version,
            'ocupacion_id' => $this->ocupacion_id,
            'cupo_numero' => $this->cupo_numero,
            'permisos' => array_map(
                fn (PermisoEfectivo $p) => [
                    'codigo' => $p->codigo,
                    'alcance' => $p->alcance->value,
                    'origen' => $p->origen,
                ],
                $this->permisos,
            ),
        ];
    }
}