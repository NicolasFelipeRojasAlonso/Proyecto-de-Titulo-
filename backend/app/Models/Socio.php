<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Socio extends Model
{
    protected $fillable = [
        'user_id',
        'run',
        'grado',
        'calidad_contractual',
        'fecha_ingreso',
        'fecha_cese',
        'fecha_habilitacion_beneficios',
        'unidad',
        'prevision',
    ];

    protected function casts(): array
    {
        return [
            'fecha_ingreso' => 'date',
            'fecha_cese' => 'date',
            'fecha_habilitacion_beneficios' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class);
    }

    public function movimientosCupo(): HasMany
    {
        return $this->hasMany(CupoMovimiento::class);
    }

    public function cargasFamiliares(): HasMany
    {
        return $this->hasMany(CargaFamiliar::class);
    }
}