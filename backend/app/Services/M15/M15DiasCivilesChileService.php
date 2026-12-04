<?php

namespace App\Services\M15;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class M15DiasCivilesChileService
{
    private const TZ = 'America/Santiago';

    public function diasTranscurridos(?CarbonInterface $inicio): ?int
    {
        if ($inicio === null) {
            return null;
        }

        $ref = Carbon::now(self::TZ)->startOfDay();
        $desde = Carbon::instance($inicio)->timezone(self::TZ)->startOfDay();
        if ($desde->greaterThan($ref)) {
            return null;
        }

        return (int) $desde->diffInDays($ref);
    }
}