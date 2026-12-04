<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M06ImportacionBonosIncidencia extends Model
{
    public $timestamps = false;

    protected $table = 'm06_importacion_bonos_incidencias';

    protected $fillable = [
        'importacion_id',
        'hoja',
        'numero_fila',
        'columna',
        'codigo',
        'mensaje',
        'bloqueante',
        'socio_id',
    ];

    protected function casts(): array
    {
        return [
            'bloqueante' => 'boolean',
        ];
    }

    public function importacion(): BelongsTo
    {
        return $this->belongsTo(M06ImportacionBonos::class, 'importacion_id');
    }
}