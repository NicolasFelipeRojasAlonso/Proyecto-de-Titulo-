<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanzasRectificacionReembolso extends Model
{
    protected $table = 'finanzas_rectificaciones_reembolso';

    protected $fillable = [
        'movimiento_financiero_id',
        'contramovimiento_id',
        'pago_id',
        'solicitud_id',
        'causal',
        'restituyo_cupo',
        'cupo_ajuste_id',
        'anio_cupo_restituido',
        'documento_id',
        'motivo',
        'fecha_efectiva',
        'actor_id',
    ];

    protected function casts(): array
    {
        return [
            'fecha_efectiva' => 'date',
            'restituyo_cupo' => 'boolean',
        ];
    }

    public function movimientoOriginal(): BelongsTo
    {
        return $this->belongsTo(MovimientoFinanciero::class, 'movimiento_financiero_id');
    }

    public function contramovimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoFinanciero::class, 'contramovimiento_id');
    }

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class);
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }
}