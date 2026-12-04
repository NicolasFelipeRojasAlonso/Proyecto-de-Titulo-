<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class M06Liquidacion extends Model
{
    protected $table = 'm06_liquidaciones';

    protected $fillable = [
        'beneficio_codigo',
        'periodo_clave',
        'fecha_corte',
        'fecha_referencia_regla',
        'estado',
        'version',
        'respaldo_documento_id',
        'origen_candidatos',
        'importacion_activa_id',
        'revision_activa_id',
        'revision_confirmada_id',
        'evidencia_acuerdo_id',
        'importe_acreditado_clp',
        'creado_por',
        'candidatos_generados_at',
    ];

    protected function casts(): array
    {
        return [
            'fecha_corte' => 'date',
            'fecha_referencia_regla' => 'date',
            'candidatos_generados_at' => 'datetime',
        ];
    }

    public function revisiones(): HasMany
    {
        return $this->hasMany(M06LiquidacionRevision::class, 'liquidacion_id');
    }

    public function revisionActiva(): BelongsTo
    {
        return $this->belongsTo(M06LiquidacionRevision::class, 'revision_activa_id');
    }
}