<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class M06LiquidacionRevision extends Model
{
    protected $table = 'm06_liquidacion_revisiones';

    protected $fillable = [
        'liquidacion_id',
        'numero',
        'estado',
        'regla_version_id',
        'programacion_id',
        'base_version_id',
        'huella',
        'total_clp',
        'incluidas',
        'excluidas',
        'incidencias_bloqueantes',
        'calculada_at',
        'validada_at',
    ];

    protected function casts(): array
    {
        return [
            'calculada_at' => 'datetime',
            'validada_at' => 'datetime',
        ];
    }

    public function liquidacion(): BelongsTo
    {
        return $this->belongsTo(M06Liquidacion::class, 'liquidacion_id');
    }

    public function partidas(): HasMany
    {
        return $this->hasMany(M06LiquidacionPartida::class, 'revision_id');
    }
}