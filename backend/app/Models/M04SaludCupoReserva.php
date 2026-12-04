<?php

namespace App\Models;

use App\Enums\EstadoReservaCupoSalud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M04SaludCupoReserva extends Model
{
    protected $table = 'm04_salud_cupo_reservas';

    protected $fillable = [
        'socio_id',
        'anio',
        'solicitud_id',
        'gasto_declarado_clp',
        'monto_reservado_clp',
        'estado',
        'recorte_rn07',
        'reservado_at',
        'cerrado_at',
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoReservaCupoSalud::class,
            'recorte_rn07' => 'boolean',
            'reservado_at' => 'datetime',
            'cerrado_at' => 'datetime',
        ];
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }
}