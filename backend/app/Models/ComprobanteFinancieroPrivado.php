<?php

namespace App\Models;

use App\Enums\TipoComprobanteFinancieroM07;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComprobanteFinancieroPrivado extends Model
{
    protected $table = 'comprobantes_financieros_privados';

    protected $fillable = [
        'periodo_aporte_id',
        'tipo_comprobante',
        'ruta_interna',
        'nombre_original',
        'mime',
        'extension',
        'sha256',
        'tamanio_bytes',
        'subido_por',
        'consumido_at',
        'consumido_en',
        'consumido_referencia_id',
    ];

    protected function casts(): array
    {
        return [
            'periodo_aporte_id' => 'integer',
            'tamanio_bytes' => 'integer',
            'consumido_at' => 'datetime',
            'tipo_comprobante' => TipoComprobanteFinancieroM07::class,
        ];
    }

    public function periodoAporte(): BelongsTo
    {
        return $this->belongsTo(PeriodoAporte::class, 'periodo_aporte_id');
    }

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }

    public function estaDisponible(): bool
    {
        return $this->consumido_at === null;
    }
}