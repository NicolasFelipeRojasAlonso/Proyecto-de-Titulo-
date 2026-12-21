<?php

namespace App\Models;

use App\Enums\EstadoReporteSocio;
use App\Enums\TipoReporteSocio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReporteSocioSolicitud extends Model
{
    protected $table = 'reporte_socio_solicitudes';

    protected $fillable = [
        'public_id',
        'tipo',
        'socio_id',
        'solicitante_user_id',
        'anio',
        'secciones',
        'parametros',
        'revision_salud',
        'revision_aportes',
        'revision_ayudas',
        'idempotency_key',
        'estado',
        'resultado_codigo',
        'archivo_ruta',
        'operacion_id',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoReporteSocio::class,
            'estado' => EstadoReporteSocio::class,
            'secciones' => 'array',
            'parametros' => 'array',
            'anio' => 'integer',
        ];
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitante_user_id');
    }
}