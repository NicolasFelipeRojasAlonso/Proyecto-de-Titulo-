<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M06LiquidacionPartida extends Model
{
    protected $table = 'm06_liquidacion_partidas';

    protected $fillable = [
        'revision_id',
        'socio_id',
        'clave_otorgamiento',
        'decision',
        'motivo',
        'hechos_m02',
        'base_clp',
        'tasa_pct',
        'importe_exacto_clp',
        'importe_clp',
        'incidencia_bloqueante',
        'congelada',
        'm09_entrega_id',
        'm09_orden_id',
        'acreditado_at',
        'cerrada_sin_pago_at',
        'cerrada_sin_pago_motivo',
    ];

    protected function casts(): array
    {
        return [
            'hechos_m02' => 'array',
            'incidencia_bloqueante' => 'boolean',
            'congelada' => 'boolean',
            'acreditado_at' => 'datetime',
            'cerrada_sin_pago_at' => 'datetime',
        ];
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(M06LiquidacionRevision::class, 'revision_id');
    }
}