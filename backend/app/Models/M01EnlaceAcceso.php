<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class M01EnlaceAcceso extends Model
{
    protected $table = 'm01_enlaces_acceso';

    protected $fillable = [
        'user_id',
        'proposito',
        'token_hash',
        'enlace_version',
        'auth_version_emision',
        'expires_at',
        'consumed_at',
        'revoked_at',
        'motivo_codigo',
        'actor_id',
        'contacto_destino',
        'recuperacion_asistida_caso_id',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vigente(CarbonInterface $ahora): bool
    {
        return $this->consumed_at === null
            && $this->revoked_at === null
            && $this->expires_at->greaterThan($ahora);
    }
}