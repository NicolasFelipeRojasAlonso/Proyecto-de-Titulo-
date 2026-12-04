<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M09EntregaBeneficio extends Model
{
    public $timestamps = false;

    protected $table = 'm09_entregas_beneficio';

    protected $fillable = [
        'beneficio_solicitud_id',
        'liquidacion_partida_id',
        'socio_id',
        'origen_modulo',
        'origen_folio',
        'importe_clp',
        'estado',
        'idempotency_key',
        'payload',
        'creada_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'creada_at' => 'datetime',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(BeneficioSolicitud::class, 'beneficio_solicitud_id');
    }
}