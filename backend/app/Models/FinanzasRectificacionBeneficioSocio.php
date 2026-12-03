<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanzasRectificacionBeneficioSocio extends Model
{
    protected $table = 'finanzas_rectificaciones_beneficio_socio';

    protected $fillable = [
        'movimiento_financiero_id',
        'contramovimiento_id',
        'm09_orden_id',
        'liquidacion_partida_id',
        'causal',
        'documento_id',
        'motivo',
        'fecha_efectiva',
        'actor_id',
    ];

    protected function casts(): array
    {
        return [
            'fecha_efectiva' => 'date',
        ];
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoFinanciero::class, 'movimiento_financiero_id');
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(M09OrdenPago::class, 'm09_orden_id');
    }

    public function partida(): BelongsTo
    {
        return $this->belongsTo(M06LiquidacionPartida::class, 'liquidacion_partida_id');
    }
}