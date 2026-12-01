<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PeriodoAporte extends Model
{
    protected $table = 'periodos_aporte';

    protected $fillable = [
        'periodo',
        'version_vigente',
    ];

    protected function casts(): array
    {
        return [
            'periodo' => 'date',
        ];
    }

    public function importaciones(): HasMany
    {
        return $this->hasMany(ImportacionDescuento::class, 'periodo_aporte_id');
    }
}