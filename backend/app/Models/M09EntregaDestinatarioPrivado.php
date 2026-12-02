<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M09EntregaDestinatarioPrivado extends Model
{
    protected $table = 'm09_entrega_destinatario_privado';

    protected $fillable = [
        'entrega_id',
        'datos_cifrados',
    ];

    public function entrega(): BelongsTo
    {
        return $this->belongsTo(M09EntregaBeneficio::class, 'entrega_id');
    }
}