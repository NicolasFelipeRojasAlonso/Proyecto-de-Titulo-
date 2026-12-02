<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pago extends Model
{
    protected $fillable = [
        'solicitud_id',
        'registrado_por',
        'medio',
        'referencia',
        'fecha_pago',
        'monto',
        'cartola_movimiento_id',
        'movimiento_financiero_id',
        'estado_recepcion',
        'colilla_documento_id',
    ];

    protected function casts(): array
    {
        return [
            'fecha_pago' => 'date',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }

    public function registrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    public function movimientoFinanciero(): BelongsTo
    {
        return $this->belongsTo(MovimientoFinanciero::class, 'movimiento_financiero_id');
    }
}