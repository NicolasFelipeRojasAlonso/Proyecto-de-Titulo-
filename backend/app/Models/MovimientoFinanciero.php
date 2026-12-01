<?php

namespace App\Models;

use App\Enums\Finanzas\CategoriaMovimientoFinanciero;
use App\Enums\Finanzas\EstadoImputacionMovimiento;
use App\Enums\Finanzas\OrigenMovimientoFinanciero;
use App\Enums\Finanzas\SentidoMovimientoFinanciero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MovimientoFinanciero extends Model
{
    protected $table = 'movimientos_financieros';

    protected $fillable = [
        'cuenta_id',
        'categoria',
        'sentido',
        'origen',
        'monto_clp',
        'fecha_efectiva',
        'medio',
        'referencia',
        'referencia_normalizada',
        'documento_id',
        'estado',
        'imputacion_estado',
        'registrado_por',
        'movimiento_original_id',
    ];

    protected function casts(): array
    {
        return [
            'categoria' => CategoriaMovimientoFinanciero::class,
            'sentido' => SentidoMovimientoFinanciero::class,
            'origen' => OrigenMovimientoFinanciero::class,
            'imputacion_estado' => EstadoImputacionMovimiento::class,
            'fecha_efectiva' => 'date',
        ];
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(CuentaCaja::class, 'cuenta_id');
    }

    public function cotejoAporte(): HasOne
    {
        return $this->hasOne(CotejoFinancieroAporte::class, 'movimiento_financiero_id');
    }

    public function abonoAporte(): HasOne
    {
        return $this->hasOne(AbonoAporte::class, 'movimiento_financiero_id');
    }
}