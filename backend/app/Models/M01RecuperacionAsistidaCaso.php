<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M01RecuperacionAsistidaCaso extends Model
{
    protected $table = 'm01_recuperacion_asistida_casos';

    protected $fillable = [
        'folio',
        'titular_user_id',
        'actor_apertura_id',
        'estado',
        'motivo',
        'evidencia_id',
        'version_control',
        'contacto_email_normalizado',
        'actor_resolucion_id',
        'resuelto_at',
    ];

    protected function casts(): array
    {
        return [
            'resuelto_at' => 'datetime',
        ];
    }

    public function titular(): BelongsTo
    {
        return $this->belongsTo(User::class, 'titular_user_id');
    }
}