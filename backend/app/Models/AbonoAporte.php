<?php

namespace App\Models;

use App\Enums\TipoAbonoAporte;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AbonoAporte extends Model
{
    protected $table = 'abonos_aporte';

    protected $fillable = [
        'periodo_aporte_id',
        'movimiento_financiero_id',
        'documento_id',
        'tipo',
        'corrige_id',
        'monto_clp',
        'fecha_efectiva',
        'actor_id',
        'motivo',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoAbonoAporte::class,
            'fecha_efectiva' => 'date',
        ];
    }

    public function periodoAporte(): BelongsTo
    {
        return $this->belongsTo(PeriodoAporte::class, 'periodo_aporte_id');
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoFinanciero::class, 'movimiento_financiero_id');
    }
}