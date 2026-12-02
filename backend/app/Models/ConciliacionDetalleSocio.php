<?php

namespace App\Models;

use App\Enums\EstadoIndividualConciliacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConciliacionDetalleSocio extends Model
{
    protected $table = 'conciliacion_detalle_socio';

    protected $fillable = [
        'conciliacion_aporte_id',
        'socio_id',
        'base_socio_id',
        'descuento_id',
        'esperado_clp',
        'retenido_clp',
        'pago_directo_neto_clp',
        'brecha_clp',
        'estado',
        'causas',
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoIndividualConciliacion::class,
            'causas' => 'array',
        ];
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }

    public function conciliacion(): BelongsTo
    {
        return $this->belongsTo(ConciliacionAporte::class, 'conciliacion_aporte_id');
    }
}