<?php

namespace App\Enums;

enum AlcanceM11: string
{
    case Propio = 'PROPIO';
    case Asignado = 'ASIGNADO';
    case Comite = 'COMITE';
    case Global = 'GLOBAL';

  public function peso(): int
    {
        return match ($this) {
            self::Propio => 1,
            self::Asignado => 2,
            self::Comite => 3,
            self::Global => 4,
        };
    }

    public function cubre(self $requerido): bool
    {
        return $this->peso() >= $requerido->peso();
    }

    public static function tryFromString(?string $valor): ?self
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return self::tryFrom(strtoupper($valor));
    }
}