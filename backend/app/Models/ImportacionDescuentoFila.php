<?php

namespace App\Models;

use App\Enums\EstadoImportacionFila;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportacionDescuentoFila extends Model
{
    protected $table = 'importacion_descuento_filas';

    protected $fillable = [
        'importacion_descuento_id',
        'hoja',
        'numero_fila',
        'codigo_movimiento',
        'nombre',
        'apellido',
        'run_texto',
        'run_normalizado',
        'socio_id',
        'monto_clp',
        'fecha_pago',
        'estado_fila',
        'incidencias',
    ];

    protected function casts(): array
    {
        return [
            'fecha_pago' => 'date',
            'estado_fila' => EstadoImportacionFila::class,
            'incidencias' => 'array',
        ];
    }

    public function importacion(): BelongsTo
    {
        return $this->belongsTo(ImportacionDescuento::class, 'importacion_descuento_id');
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }
}