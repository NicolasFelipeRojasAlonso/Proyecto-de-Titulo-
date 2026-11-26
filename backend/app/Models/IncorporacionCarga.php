<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncorporacionCarga extends Model
{
    protected $table = 'incorporacion_cargas';

    protected $fillable = [
        'solicitud_incorporacion_id',
        'nombre',
        'run',
    ];

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudIncorporacion::class, 'solicitud_incorporacion_id');
    }
}