<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class M15EventoPendiente extends Model
{
    protected $table = 'm15_eventos_pendientes';

    protected $fillable = [
        'evento_id',
        'productor',
        'tipo_evento',
        'version_esquema',
        'entidad_tipo',
        'entidad_ref',
        'correlacion_id',
        'ocurrido_at',
        'payload',
        'estado',
        'intento_id',
        'lease_hasta',
        'consumido_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'ocurrido_at' => 'datetime',
            'lease_hasta' => 'datetime',
            'consumido_at' => 'datetime',
        ];
    }
}