<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncorporacionHistorial extends Model
{
    public $timestamps = false;

    protected $table = 'incorporacion_historial';

    protected $fillable = [
        'solicitud_incorporacion_id',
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
        return $this->belongsTo(SolicitudIncorporacion::class, 'solicitud_incorporacion_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}