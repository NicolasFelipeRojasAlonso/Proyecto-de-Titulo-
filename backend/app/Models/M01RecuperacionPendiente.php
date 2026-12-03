<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class M01RecuperacionPendiente extends Model
{
    protected $table = 'm01_recuperacion_pendiente';

    protected $fillable = [
        'email_normalizado',
        'correlacion_id',
        'estado',
    ];
}