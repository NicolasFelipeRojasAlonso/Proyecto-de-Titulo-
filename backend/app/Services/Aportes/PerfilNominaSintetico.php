<?php

namespace App\Services\Aportes;

final class PerfilNominaSintetico
{
    /**
     * @return array<string, mixed>
     */
    public static function resolver(string $codigo, int $version): array
    {
        $perfiles = config('bienestar.aportes.perfiles', []);
        if (! isset($perfiles[$codigo])) {
            throw new \DomainException('Perfil de nómina no registrado.');
        }
        $perfil = $perfiles[$codigo];
        if ((int) ($perfil['version'] ?? 0) !== $version) {
            throw new \DomainException('La versión del perfil no coincide con la configuración vigente.');
        }

        return $perfil;
    }
}