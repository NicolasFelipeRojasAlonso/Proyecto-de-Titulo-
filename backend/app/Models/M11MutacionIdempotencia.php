<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class M11MutacionIdempotencia extends Model
{
    protected $table = 'm11_mutacion_idempotencia';

    protected $fillable = [
        'clave',
        'actor_id',
        'accion',
        'recurso_tipo',
        'recurso_id',
        'http_status',
        'resultado',
    ];

    protected function casts(): array
    {
        return [
            'resultado' => 'array',
        ];
    }
}