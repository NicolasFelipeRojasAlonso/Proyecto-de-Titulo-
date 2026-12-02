<?php

namespace App\Services\M06;

final class PerfilBonosSintetico
{
    /**
     * @return array<string, mixed>
     */
    public static function resolver(string $codigo, int $version): array
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \DomainException('Perfiles sintéticos de bonos solo en local/testing.');
        }
        $permitidos = config('bienestar.bonos_masivos.perfiles_solo_desarrollo', []);
        if (! in_array($codigo, $permitidos, true)) {
            throw new \DomainException('Perfil de bonos no habilitado en este entorno.');
        }
        $perfiles = config('bienestar.bonos_masivos.perfiles', []);
        if (! isset($perfiles[$codigo])) {
            throw new \DomainException('Perfil de bonos no registrado.');
        }
        $perfil = $perfiles[$codigo];
        if ((int) ($perfil['version'] ?? 0) !== $version) {
            throw new \DomainException('La versión del perfil no coincide.');
        }

        return $perfil;
    }
}