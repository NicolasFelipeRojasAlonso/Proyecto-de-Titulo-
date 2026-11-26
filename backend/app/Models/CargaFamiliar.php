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
    ];

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class);
    }
}