<?php

namespace App\Services\M11\Usuarios;

use App\Enums\AlcanceM11;
use App\Models\M11EventoAuditoria;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class ConsultaHistorialUsuarioSeguridadService
{
    private const PERMISO_HISTORIAL = 'seguridad.historial.consultar';

    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function historial(
        User $actor,
        int $usuarioId,
        int $page,
        int $perPage,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $this->assertAlcanceSobreUsuario($actor, $usuarioId, $ahoraUtc);

        if (! User::query()->whereKey($usuarioId)->exists()) {
            abort(404);
        }

        $ocupacionIds = DB::table('ocupaciones_directivas')->where('usuario_id', $usuarioId)->pluck('id')->all();

        /** @var LengthAwarePaginator<int, M11EventoAuditoria> $paginator */
        $paginator = M11EventoAuditoria::query()
            ->where(function ($q) use ($usuarioId, $ocupacionIds) {
                $q->where('actor_id', $usuarioId);
                if ($ocupacionIds !== []) {
                    $q->orWhereIn('ocupacion_id', $ocupacionIds);
                }
                $q->orWhere('detalle->usuario_id', $usuarioId)
                    ->orWhere('detalle->usuario_sucesor_id', $usuarioId)
                    ->orWhere('detalle->titular_anterior_id', $usuarioId);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => $paginator->getCollection()->map(fn (M11EventoAuditoria $e) => [
                'id' => $e->id,
                'codigo' => $e->codigo,
                'actor_id' => $e->actor_id,
                'cupo_numero' => $e->cupo_numero,
                'ocupacion_id' => $e->ocupacion_id,
                'version_control' => $e->version_control,
                'detalle' => $e->detalle,
                'registrado_at' => $e->created_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'version_control' => (int) DB::table('acceso_control')->where('id', 1)->value('version'),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'links' => [
                'next' => $paginator->nextPageUrl(),
                'prev' => $paginator->previousPageUrl(),
            ],
        ];
    }

    private function assertAlcanceSobreUsuario(User $actor, int $usuarioObjetivoId, ?CarbonInterface $ahoraUtc): void
    {
        if ($this->autorizacion->autorizar($actor, self::PERMISO_HISTORIAL, AlcanceM11::Global, [], $ahoraUtc)) {
            return;
        }

        if ($this->autorizacion->autorizar($actor, self::PERMISO_HISTORIAL, AlcanceM11::Comite, [], $ahoraUtc)) {
            $perteneceComite = DB::table('ocupaciones_directivas')
                ->where('usuario_id', $usuarioObjetivoId)
                ->whereIn('estado', ['HABILITADO', 'SUSPENDIDO', 'RESERVADO'])
                ->exists();
            if ($perteneceComite) {
                return;
            }
        }

        abort(403);
    }
}