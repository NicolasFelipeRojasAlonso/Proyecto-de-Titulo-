<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DescuentoSocio extends Model
{
    protected $table = 'descuentos_socio';

    protected $fillable = [
        'importacion_descuento_id',
        'importacion_descuento_fila_id',
        'socio_id',
        'codigo',
        'monto_clp',
        'fecha_pago',
    ];

    protected function casts(): array
    {
        return [
            'fecha_pago' => 'date',
        ];
    }

    public function importacion(): BelongsTo
    {
        return $this->belongsTo(ImportacionDescuento::class, 'importacion_descuento_id');
    }

    public function fila(): BelongsTo
    {
        return $this->belongsTo(ImportacionDescuentoFila::class, 'importacion_descuento_fila_id');
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }
}