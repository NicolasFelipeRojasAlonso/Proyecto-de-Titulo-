<?php

namespace App\Models;

use App\Enums\EstadoBaseAportePeriodo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BaseAportePeriodo extends Model
{
    protected $table = 'bases_aporte_periodo';

    protected $fillable = [
        'periodo_aporte_id',
        'version',
        'fuente_ref',
        'documento_id',
        'estado',
        'criterio_corte',
        'regla_version',
        'certificado_por_ref',
        'certificado_at',
        'registrado_por',
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoBaseAportePeriodo::class,
            'certificado_at' => 'datetime',
        ];
    }

    public function periodoAporte(): BelongsTo
    {
        return $this->belongsTo(PeriodoAporte::class, 'periodo_aporte_id');
    }

    public function socios(): HasMany
    {
        return $this->hasMany(BaseAporteSocio::class, 'base_periodo_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}