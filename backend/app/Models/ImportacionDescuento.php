<?php

namespace App\Models;

use App\Enums\EstadoImportacionDescuento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportacionDescuento extends Model
{
    protected $table = 'importaciones_descuento';

    protected $fillable = [
        'periodo_aporte_id',
        'perfil_codigo',
        'perfil_version',
        'estado',
        'nombre_original',
        'mime',
        'tamano_bytes',
        'sha256_archivo',
        'ruta_interna',
        'cargado_por',
        'contadores',
        'total_monto_clp',
        'validada_at',
        'confirmado_por',
        'confirmado_at',
        'descartado_por',
        'descartado_at',
        'motivo_descarte',
        'reemplaza_importacion_id',
        'motivo_reemplazo',
    ];

    protected function casts(): array
    {
        return [
            'estado' => EstadoImportacionDescuento::class,
            'contadores' => 'array',
            'validada_at' => 'datetime',
            'confirmado_at' => 'datetime',
            'descartado_at' => 'datetime',
        ];
    }

    public function reemplazaImportacion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reemplaza_importacion_id');
    }

    public function sustituidaPor(): HasMany
    {
        return $this->hasMany(self::class, 'reemplaza_importacion_id');
    }

    public function descuentosSocio(): HasMany
    {
        return $this->hasMany(DescuentoSocio::class, 'importacion_descuento_id');
    }

    public function periodoAporte(): BelongsTo
    {
        return $this->belongsTo(PeriodoAporte::class, 'periodo_aporte_id');
    }

    public function cargadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cargado_por');
    }

    public function filas(): HasMany
    {
        return $this->hasMany(ImportacionDescuentoFila::class, 'importacion_descuento_id');
    }
}