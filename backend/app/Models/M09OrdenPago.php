<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M09OrdenPago extends Model
{
    protected $table = 'm09_ordenes_pago';

    protected $fillable = [
        'entrega_beneficio_id',
        'beneficio_solicitud_id',
        'liquidacion_partida_id',
        'socio_id',
        'folio_origen',
        'concepto',
        'importe_clp',
        'revision',
        'evidencia_acta_id',
        'estado',
        'pago_a_tercero',
        'revision_origen_expediente',
        'autorizacion_destinatario_hash',
        'cartola_movimiento_id',
        'movimiento_financiero_id',
        'cuenta_id',
        'comprobante_ruta',
        'comprobante_nombre',
        'visado_por',
        'visado_at',
        'registrado_por',
        'registrado_at',
        'referencia_pago',
        'fecha_pago_efectiva',
    ];

    protected function casts(): array
    {
        return [
            'pago_a_tercero' => 'boolean',
            'visado_at' => 'datetime',
            'registrado_at' => 'datetime',
            'fecha_pago_efectiva' => 'date',
        ];
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(BeneficioSolicitud::class, 'beneficio_solicitud_id');
    }

    public function entrega(): BelongsTo
    {
        return $this->belongsTo(M09EntregaBeneficio::class, 'entrega_beneficio_id');
    }
}