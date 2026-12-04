<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BeneficioSolicitudVoto extends Model
{
    public $timestamps = false;

    protected $table = 'beneficios_solicitud_votos';

    protected $fillable = [
        'solicitud_id',
        'revision_expediente',
        'votante_user_id',
        'posicion',
        'evidencia_acta_id',
        'registrado_at',
    ];

    protected function casts(): array
    {
        return [
            'revision_expediente' => 'integer',
            'evidencia_acta_id' => 'integer',
            'registrado_at' => 'datetime',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(BeneficioSolicitud::class, 'solicitud_id');
    }

    public function votante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'votante_user_id');
    }
}