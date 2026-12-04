<?php

namespace App\Services\M15;

use App\Enums\AlcanceM11;
use App\Enums\EstadoOcupacionDirectiva;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class M15AporteConciliacionDestinatariosService
{
    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly M15EscalacionAlcanceModuloService $alcanceAvisos,
    ) {}

    /**
     * @return Collection<int, User>
     */
    public function destinatariosAdministrativos(): Collection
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
            if (! $user->esDirectorio() || ! $this->alcanceAvisos->puedeConsultarAvisos($user)) {
                continue;
            }
            if (! $this->autorizacion->autorizar($user, 'aportes.conciliacion.confirmar', AlcanceM11::Comite)
                && ! $this->autorizacion->autorizar($user, 'aportes.conciliacion.confirmar', AlcanceM11::Global)) {
                continue;
            }
            $out->push($user);
        }

        return $out;
    }
}