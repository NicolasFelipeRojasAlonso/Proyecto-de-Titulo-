<?php

namespace App\Models;

use App\Enums\CondicionBaseAporteSocio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BaseAporteSocio extends Model
{
    protected $table = 'bases_aporte_socio';

    protected $fillable = [
        'base_periodo_id',
        'socio_id',
        'vigencia_ref',
        'autorizacion_ref',
        'condicion',
        'sueldo_base_clp',
        'esperado_clp',
        'tasa',
        'causal_ref',
    ];

    protected function casts(): array
    {
        return [
            'condicion' => CondicionBaseAporteSocio::class,
        ];
    }

    public function basePeriodo(): BelongsTo
    {
        return $this->belongsTo(BaseAportePeriodo::class, 'base_periodo_id');
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }
}