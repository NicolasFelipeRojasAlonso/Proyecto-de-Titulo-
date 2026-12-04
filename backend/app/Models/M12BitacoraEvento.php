<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class M12BitacoraEvento extends Model
{
    public $incrementing = false;

    protected $table = 'm12_bitacora_eventos';

    protected $keyType = 'string';

    public $timestamps = false;

    protected $casts = [
        'cambio' => 'array',
        'registrado_at' => 'datetime',
    ];

    protected $fillable = [
        'event_id',
        'productor',
        'operacion_id',
        'secuencia',
        'correlacion_id',
        'modulo',
        'accion',
        'tipo_entidad',
        'entidad_id',
        'resultado',
        'actor_user_id',
        'version_esquema',
        'cambio',
        'registrado_at',
        'evento_m11_ref',
    ];
}