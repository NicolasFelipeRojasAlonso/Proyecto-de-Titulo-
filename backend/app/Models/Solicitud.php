<?php

namespace App\Models;

use App\Enums\EstadoSolicitud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Solicitud extends Model
{
    protected $table = 'solicitudes';

    protected $fillable = [
        'socio_id',
        'folio',
        'tipo_prestacion',
        'fecha_prestacion',
        'monto_solicitado',
        'monto_aprobado',
        'prevision',
        'estado',
        'revision_expediente',
        'ultima_observacion',
    ];

    protected function casts(): array
    {
        return [
            'fecha_prestacion' => 'date',
            'estado' => EstadoSolicitud::class,
        ];
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(SolicitudDocumento::class);
    }

    public function historial(): HasMany
    {
        return $this->hasMany(SolicitudHistorial::class);
    }

    public function pago(): HasOne
    {
        return $this->hasOne(Pago::class);
    }
}