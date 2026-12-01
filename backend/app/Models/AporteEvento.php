<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AporteEvento extends Model
{
    public $timestamps = false;

    protected $table = 'aporte_eventos';

    protected $fillable = [
        'codigo',
        'periodo_aporte_id',
        'importacion_descuento_id',
        'user_id',
        'detalle',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'detalle' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function importacion(): BelongsTo
    {
        return $this->belongsTo(ImportacionDescuento::class, 'importacion_descuento_id');
    }
}