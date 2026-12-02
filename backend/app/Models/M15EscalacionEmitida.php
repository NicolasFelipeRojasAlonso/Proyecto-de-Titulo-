<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M15EscalacionEmitida extends Model
{
    protected $table = 'm15_escalaciones_emitidas';

    protected $fillable = [
        'dedup_key',
        'tipo_expediente',
        'entidad_id',
        'ciclo_inicio_at',
        'nivel',
        'destinatario_id',
        'politica_rf20_version',
        'notificacion_id',
        'estado',
        'emitida_at',
        'cancelada_at',
    ];

    protected function casts(): array
    {
        return [
            'ciclo_inicio_at' => 'datetime',
            'emitida_at' => 'datetime',
            'cancelada_at' => 'datetime',
        ];
    }

    public function notificacion(): BelongsTo
    {
        return $this->belongsTo(M15Notificacion::class, 'notificacion_id');
    }
}