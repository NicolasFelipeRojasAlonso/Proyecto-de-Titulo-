<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M15EntregaCorreo extends Model
{
    protected $table = 'm15_entregas_correo';

    protected $fillable = [
        'notificacion_id',
        'destinatario_id',
        'canal',
        'estado',
        'intentos',
        'proveedor_mensaje_id',
        'ultimo_error',
        'cancelada_at',
        'enviada_at',
    ];

    protected function casts(): array
    {
        return [
            'cancelada_at' => 'datetime',
            'enviada_at' => 'datetime',
        ];
    }

    public function notificacion(): BelongsTo
    {
        return $this->belongsTo(M15Notificacion::class, 'notificacion_id');
    }

    public function destinatario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'destinatario_id');
    }
}