<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M01CorreoSim extends Model
{
    protected $table = 'm01_correo_sim';

    protected $fillable = [
        'user_id',
        'enlace_acceso_id',
        'proposito',
        'destinatario',
        'ruta_portal',
        'token_sello',
        'estado',
        'intentos',
        'proveedor_mensaje_id',
        'ultimo_error',
        'cancelada_at',
        'enviada_at',
        'vence_at',
    ];

    protected function casts(): array
    {
        return [
            'cancelada_at' => 'datetime',
            'enviada_at' => 'datetime',
            'vence_at' => 'datetime',
        ];
    }

    public function enlace(): BelongsTo
    {
        return $this->belongsTo(M01EnlaceAcceso::class, 'enlace_acceso_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}