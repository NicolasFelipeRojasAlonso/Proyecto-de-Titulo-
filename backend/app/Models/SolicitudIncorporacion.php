<?php

namespace App\Models;

use App\Enums\EstadoIncorporacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SolicitudIncorporacion extends Model
{
    protected $table = 'solicitudes_incorporacion';

    protected $fillable = [
        'user_id',
        'folio',
        'nombre',
        'run',
        'grado',
        'calidad_contractual',
        'acepta_descuento_4',
        'estado',
        'observacion_resolucion',
        'resuelto_por',
        'resuelto_at',
    ];

    protected function casts(): array
    {
        return [
            'acepta_descuento_4' => 'boolean',
            'estado' => EstadoIncorporacion::class,
            'resuelto_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resueltoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelto_por');
    }

    public function cargas(): HasMany
    {
        return $this->hasMany(IncorporacionCarga::class, 'solicitud_incorporacion_id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(IncorporacionHistorial::class, 'solicitud_incorporacion_id');
    }
}