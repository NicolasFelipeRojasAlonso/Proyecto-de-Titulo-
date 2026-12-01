<?php

namespace App\Models;

use App\Enums\EstadoConciliacionAporte;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConciliacionAporte extends Model
{
    protected $table = 'conciliaciones_aporte';

    protected $fillable = [
        'periodo_aporte_id',
        'version',
        'version_anterior',
        'importacion_descuento_id',
        'base_periodo_id',
        'estado',
        'total_nomina_clp',
        'total_abono_clp',
        'total_directos_clp',
        'diferencia_global_clp',
        'huella',
        'creado_por',
        'revisado_at',
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoConciliacionAporte::class,
            'revisado_at' => 'datetime',
        ];
    }

    public function periodoAporte(): BelongsTo
    {
        return $this->belongsTo(PeriodoAporte::class, 'periodo_aporte_id');
    }

    public function importacion(): BelongsTo
    {
        return $this->belongsTo(ImportacionDescuento::class, 'importacion_descuento_id');
    }

    public function basePeriodo(): BelongsTo
    {
        return $this->belongsTo(BaseAportePeriodo::class, 'base_periodo_id');
    }
}