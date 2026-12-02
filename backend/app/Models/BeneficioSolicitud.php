<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BeneficioSolicitud extends Model
{
    protected $table = 'beneficios_solicitudes';

    protected $fillable = [
        'socio_id',
        'beneficio_codigo',
        'regla_id',
        'estado',
        'revision',
        'revision_expediente',
        'folio',
        'fecha_evento',
        'carga_id',
        'periodo_escolar',
        'categoria_estudio',
        'clasificacion_operativa',
        'evento_catastrofe',
        'fuente_informe',
        'afectacion_acreditada',
        'socio_causante_id',
        'solicitante_user_id',
        'destinatario_pago_verificado',
        'motivo_revision_destinatario',
        'destinatario_pago_privado',
        'fecha_referencia_regla',
        'regla_version_id',
        'base_version_id',
        'base_clp',
        'tasa_pct',
        'importe_exacto_clp',
        'importe_calculado_clp',
        'elegibilidad',
        'calculo_snapshot',
        'idempotency_envio',
        'revisor_id',
        'en_revision_at',
        'mensaje_socio',
        'nota_interna',
        'evidencia_acta_id',
        'decision_at',
        'decision',
        'modalidad_resolucion',
    ];

    protected function casts(): array
    {
        return [
            'fecha_evento' => 'date',
            'fecha_referencia_regla' => 'date',
            'elegibilidad' => 'array',
            'calculo_snapshot' => 'array',
            'destinatario_pago_verificado' => 'boolean',
            'destinatario_pago_privado' => 'encrypted:array',
            'en_revision_at' => 'datetime',
            'decision_at' => 'datetime',
        ];
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(BeneficioSolicitudDocumento::class, 'solicitud_id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(BeneficioSolicitudHistorial::class, 'solicitud_id');
    }

    public function entregaM09(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(M09EntregaBeneficio::class, 'beneficio_solicitud_id');
    }

    public function votos(): HasMany
    {
        return $this->hasMany(BeneficioSolicitudVoto::class, 'solicitud_id');
    }
}