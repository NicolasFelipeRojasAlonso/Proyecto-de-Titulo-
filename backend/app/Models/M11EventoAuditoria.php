<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class M11EventoAuditoria extends Model
{
    public $timestamps = false;

    protected $table = 'm11_eventos_auditoria';

    protected $fillable = [
        'codigo',
        'actor_id',
        'cupo_numero',
        'ocupacion_id',
        'version_control',
        'detalle',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'detalle' => 'array',
            'created_at' => 'datetime',
        ];
    }
}