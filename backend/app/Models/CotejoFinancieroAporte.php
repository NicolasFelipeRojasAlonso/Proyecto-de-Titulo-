<?php

namespace App\Models;

use App\Enums\TipoCotejoFinancieroAporte;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CotejoFinancieroAporte extends Model
{
    protected $table = 'cotejo_financiero_aporte';

    protected $primaryKey = 'movimiento_financiero_id';

    public $incrementing = false;

    protected $fillable = [
        'movimiento_financiero_id',
        'periodo_aporte_id',
        'tipo',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoCotejoFinancieroAporte::class,
        ];
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoFinanciero::class, 'movimiento_financiero_id');
    }

    public function periodoAporte(): BelongsTo
    {
        return $this->belongsTo(PeriodoAporte::class, 'periodo_aporte_id');
    }
}