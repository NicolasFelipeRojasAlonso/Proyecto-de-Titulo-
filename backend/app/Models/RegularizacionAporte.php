<?php

namespace App\Models;

use App\Enums\TipoRegularizacionAporte;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegularizacionAporte extends Model
{
    protected $table = 'regularizaciones_aporte';

    protected $fillable = [
        'periodo_aporte_id',
        'socio_id',
        'movimiento_financiero_id',
        'documento_id',
        'tipo',
        'corrige_id',
        'monto_clp',
        'fecha_efectiva',
        'motivo',
        'actor_id',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoRegularizacionAporte::class,
            'fecha_efectiva' => 'date',
            'monto_clp' => 'integer',
            'documento_id' => 'integer',
        ];
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoFinanciero::class, 'movimiento_financiero_id');
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }
}