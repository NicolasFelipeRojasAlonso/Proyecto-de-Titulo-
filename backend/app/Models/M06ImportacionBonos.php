<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class M06ImportacionBonos extends Model
{
    public $timestamps = false;

    protected $table = 'm06_importaciones_bonos';

    protected $fillable = [
        'liquidacion_id',
        'perfil_codigo',
        'perfil_version',
        'sha256_archivo',
        'nombre_original',
        'ruta_interna',
        'estado',
        'filas_total',
        'filas_incluidas',
        'incidencias_total',
        'incidencias_bloqueantes',
        'creado_por',
        'cargada_at',
    ];

    protected function casts(): array
    {
        return [
            'cargada_at' => 'datetime',
        ];
    }

    public function liquidacion(): BelongsTo
    {
        return $this->belongsTo(M06Liquidacion::class, 'liquidacion_id');
    }

    public function incidencias(): HasMany
    {
        return $this->hasMany(M06ImportacionBonosIncidencia::class, 'importacion_id');
    }
}