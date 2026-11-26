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
}