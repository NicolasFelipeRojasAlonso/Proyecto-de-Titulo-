<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CuentaCaja extends Model
{
    protected $table = 'cuentas_caja';

    protected $fillable = [
        'codigo',
        'nombre',
        'medio_default',
    ];
}