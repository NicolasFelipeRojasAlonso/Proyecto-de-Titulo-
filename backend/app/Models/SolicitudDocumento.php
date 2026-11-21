<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudDocumento extends Model
{
    protected $table = 'solicitud_documentos';

    protected $fillable = [
        'solicitud_id',
        'tipo_requisito',
        'nombre_original',
        'mime',
        'tamano_bytes',
        'ruta_interna',
    ];

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }
}