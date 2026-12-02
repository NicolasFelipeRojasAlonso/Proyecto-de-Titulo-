<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CargaFamiliar extends Model
{
    protected $table = 'cargas_familiares';

    protected $fillable = [
        'socio_id',
        'nombre',
        'run',
        'estado',
        'revision_identidad',
        'fecha_nacimiento',
        'run_normalizado',
        'cobertura_historica',
        'es_canonica',
        'carga_canonica_id',
    ];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
        ];
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }
}