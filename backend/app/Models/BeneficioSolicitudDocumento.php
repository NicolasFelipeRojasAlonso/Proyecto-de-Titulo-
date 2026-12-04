<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BeneficioSolicitudDocumento extends Model
{
    public $timestamps = false;

    protected $table = 'beneficios_solicitud_documentos';

    protected $fillable = [
        'solicitud_id',
        'proposito',
        'sensibilidad',
        'es_subsanacion',
        'revision_expediente_adjunto',
        'nombre_original',
        'mime',
        'tamano_bytes',
        'ruta_interna',
        'creado_at',
    ];

    protected function casts(): array
    {
        return [
            'creado_at' => 'datetime',
            'es_subsanacion' => 'boolean',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(BeneficioSolicitud::class, 'solicitud_id');
    }
}