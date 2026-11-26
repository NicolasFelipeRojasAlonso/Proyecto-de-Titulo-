<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudHistorial extends Model
{
    public $timestamps = false;

    protected $table = 'solicitud_historial';

    protected $fillable = [
        'solicitud_id',
        'user_id',
        'accion',
        'detalle',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}