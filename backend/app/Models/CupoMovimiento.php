<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CupoMovimiento extends Model
{
    public $timestamps = false;

    protected $table = 'cupo_movimientos';

    protected $fillable = [
        'socio_id',
        'anio',
        'concepto',
        'medio',
        'referencia',
        'monto',
        'saldo_resultante',
        'solicitud_id',
        'pago_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }
}