<?php

namespace App\Services\M15;

use App\Enums\EstadoOcupacionDirectiva;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class M15EscalacionDestinatariosService
{
    public function __construct(
        private readonly M15EscalacionAlcanceModuloService $alcance,
    ) {}

    /**
     * @return Collection<int, User>
     */
    public function destinatariosAutorizados(string $tipoExpediente): Collection
    {
        $instante = now('UTC')->toDateTimeString();
        $ids = DB::table('ocupaciones_directivas as od')
            ->join('users as u', 'u.id', '=', 'od.usuario_id')
            ->where('od.estado', EstadoOcupacionDirectiva::Habilitado->value)
            ->where('od.desde_at', '<=', $instante)
            ->where(function ($q) use ($instante) {
                $q->whereNull('od.hasta_at')->orWhere('od.hasta_at', '>', $instante);
            })
            ->pluck('u.id')
            ->unique()
            ->all();

        $out = collect();
        foreach (User::query()->whereIn('id', $ids)->get() as $user) {
            if (! $user->esDirectorio()) {
                continue;
            }
            if (! $this->alcance->puedeConsultarAvisos($user)) {
                continue;
            }
            if (! $this->alcance->puedeRevisarExpediente($user, $tipoExpediente)) {
                continue;
            }
            $out->push($user);
        }

        return $out;
    }
}