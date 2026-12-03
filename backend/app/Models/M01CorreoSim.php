<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M01CorreoSim extends Model
{
    protected $table = 'm01_correo_sim';

    protected $fillable = [
        'user_id',
        'proposito',
        'destinatario',
        'ruta_portal',
        'token_sello',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}