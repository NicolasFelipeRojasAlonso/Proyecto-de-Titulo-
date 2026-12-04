<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M15Notificacion extends Model
{
    public $timestamps = false;

    protected $table = 'm15_notificaciones';

    protected $fillable = [
        'public_id',
        'evento_id',
        'destinatario_id',
        'contexto',
        'codigo_evento',
        'plantilla_version',
        'titulo',
        'destino_ruta',
        'destino_ref',
        'creada_at',
        'leida_at',
        'suprimida_at',
    ];

    protected function casts(): array
    {
        return [
            'creada_at' => 'datetime',
            'leida_at' => 'datetime',
            'suprimida_at' => 'datetime',
        ];
    }

    public function destinatario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'destinatario_id');
    }
}