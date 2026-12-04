<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BeneficioSolicitudHistorial extends Model
{
    public $timestamps = false;

    protected $table = 'beneficios_solicitud_historial';

    protected $fillable = [
        'solicitud_id',
        'actor_id',
        'accion',
        'detalle_interno',
        'mensaje_socio',
        'revision_expediente',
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
        return $this->belongsTo(BeneficioSolicitud::class, 'solicitud_id');
    }
}