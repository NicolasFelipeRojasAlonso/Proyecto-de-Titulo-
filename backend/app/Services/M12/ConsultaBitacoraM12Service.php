<?php

namespace App\Services\M12;

use App\Enums\AlcanceM11;
use App\Models\M12BitacoraEvento;
use App\Models\User;
use App\Services\Aportes\AportesAccesoM11;
use App\Services\Reembolso\ReembolsoAccesoM11;
use App\Services\M11\AutorizacionCapacidadM11;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class ConsultaBitacoraM12Service
{
    private const PERMISO = 'auditoria.evento.consultar';

    private const TZ = 'America/Santiago';

    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly AportesAccesoM11 $aportesAcceso,
        private readonly ReembolsoAccesoM11 $reembolsoAcceso,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function listar(
        User $actor,
        ?string $fechaDesde,
        ?string $fechaHasta,
        ?string $modulo,
        ?string $accion,
        ?int $actorUserId,
        ?string $cursor,
        int $perPage,
    ): array {
        $alcance = $this->alcanceConsulta($actor);
        $query = $this->baseQuery($actor, $alcance);
        $this->aplicarFiltrosCiviles($query, $fechaDesde, $fechaHasta);
        if ($modulo !== null && $modulo !== '') {
            $query->where('modulo', $modulo);
        }
        if ($accion !== null && $accion !== '') {
            $query->where('accion', $accion);
        }
        if ($actorUserId !== null) {
            $query->where('actor_user_id', $actorUserId);
        }

        if ($cursor !== null && $cursor !== '') {
            $parsed = $this->parseCursor($cursor);
            if ($parsed !== null) {
                $query->where(function (Builder $q) use ($parsed) {
                    $q->where('registrado_at', '<', $parsed['registrado_at'])
                        ->orWhere(function (Builder $q2) use ($parsed) {
                            $q2->where('registrado_at', '=', $parsed['registrado_at'])
                                ->where('event_id', '<', $parsed['event_id']);
                        });
                });
            }
        }

        $perPage = min(max($perPage, 1), 50);
        $filas = $query
            ->orderByDesc('registrado_at')
            ->orderByDesc('event_id')
            ->limit($perPage + 1)
            ->get();

        $hasMore = $filas->count() > $perPage;
        $page = $filas->take($perPage);

        $nextCursor = null;
        if ($hasMore && $page->isNotEmpty()) {
            $ultimo = $page->last();
            $nextCursor = $this->encodeCursor($ultimo->registrado_at->format('Y-m-d H:i:s'), $ultimo->event_id);
        }

        return [
            'data' => $page->map(fn (M12BitacoraEvento $e) => $this->resumen($e))->values()->all(),
            'meta' => [
                'per_page' => $perPage,
                'next_cursor' => $nextCursor,
                'zona_horaria_filtro' => self::TZ,
            ],
        ];
    }

    /**
     * @return array{data: array<string, mixed>}
     */
    public function detalle(User $actor, string $eventId): array
    {
        $alcance = $this->alcanceConsulta($actor);
        $evento = M12BitacoraEvento::query()->where('event_id', $eventId)->first();
        if ($evento === null || ! $this->visibleParaAlcance($actor, $alcance, $evento)) {
            abort(404);
        }

        return ['data' => $this->detallePayload($evento)];
    }

    private function alcanceConsulta(User $actor): ?AlcanceM11
    {
        if ($this->autorizacion->autorizar($actor, self::PERMISO, AlcanceM11::Global)) {
            return AlcanceM11::Global;
        }
        if ($this->autorizacion->autorizar($actor, self::PERMISO, AlcanceM11::Comite)) {
            return AlcanceM11::Comite;
        }
        abort(403);
    }

    private function baseQuery(User $actor, AlcanceM11 $alcance): Builder
    {
        $query = M12BitacoraEvento::query();
        if ($alcance === AlcanceM11::Global) {
            return $query;
        }

        $puedeM07 = $this->puedeConsultarEventosM07($actor);
        $puedeM04M09 = $this->puedeConsultarEventosReembolso($actor);

        return $query->where(function (Builder $q) use ($puedeM07, $puedeM04M09) {
            $q->where('modulo', 'M11')
                ->orWhereIn('actor_user_id', $this->idsUsuariosComite());
            if ($puedeM07) {
                $q->orWhere('modulo', 'M07');
            }
            if ($puedeM04M09) {
                $q->orWhereIn('modulo', ['M04', 'M09']);
            }
        });
    }

    private function visibleParaAlcance(User $actor, AlcanceM11 $alcance, M12BitacoraEvento $evento): bool
    {
        if ($alcance === AlcanceM11::Global) {
            return true;
        }

        if ($evento->modulo === 'M11') {
            return true;
        }

        if ($evento->modulo === 'M07') {
            return $this->puedeConsultarEventosM07($actor);
        }

        if ($evento->modulo === 'M04' || $evento->modulo === 'M09') {
            return $this->puedeConsultarEventosReembolso($actor);
        }

        return $evento->actor_user_id !== null
            && in_array((int) $evento->actor_user_id, $this->idsUsuariosComite(), true);
    }

    private function puedeConsultarEventosM07(User $actor): bool
    {
        return $this->aportesAcceso->puedeConsultarPeriodos($actor)
            || $this->aportesAcceso->puedeConsultarHistorial($actor);
    }

    private function puedeConsultarEventosReembolso(User $actor): bool
    {
        return $this->reembolsoAcceso->puedeConsultarSolicitudes($actor);
    }

    /**
     * @return list<int>
     */
    private function idsUsuariosComite(): array
    {
        return DB::table('ocupaciones_directivas')
            ->whereIn('estado', ['HABILITADO', 'SUSPENDIDO', 'RESERVADO'])
            ->pluck('usuario_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function aplicarFiltrosCiviles(Builder $query, ?string $desde, ?string $hasta): void
    {
        if ($desde !== null && $desde !== '') {
            $ini = Carbon::createFromFormat('Y-m-d', $desde, self::TZ)->startOfDay()->utc();
            $query->where('registrado_at', '>=', $ini);
        }
        if ($hasta !== null && $hasta !== '') {
            $fin = Carbon::createFromFormat('Y-m-d', $hasta, self::TZ)->endOfDay()->utc();
            $query->where('registrado_at', '<=', $fin);
        }
    }

    /**
     * @return array{registrado_at: string, event_id: string}|null
     */
    private function parseCursor(string $cursor): ?array
    {
        $parts = explode('|', $cursor, 2);
        if (count($parts) !== 2) {
            return null;
        }

        return ['registrado_at' => $parts[0], 'event_id' => $parts[1]];
    }

    private function encodeCursor(string $registradoAt, string $eventId): string
    {
        return $registradoAt.'|'.$eventId;
    }

    /**
     * @return array<string, mixed>
     */
    private function resumen(M12BitacoraEvento $e): array
    {
        return [
            'event_id' => $e->event_id,
            'modulo' => $e->modulo,
            'accion' => $e->accion,
            'resultado' => $e->resultado,
            'actor_user_id' => $e->actor_user_id,
            'registrado_at' => $e->registrado_at?->toIso8601String(),
            'correlacion_id' => $e->correlacion_id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detallePayload(M12BitacoraEvento $e): array
    {
        return [
            'event_id' => $e->event_id,
            'productor' => $e->productor,
            'operacion_id' => $e->operacion_id,
            'secuencia' => $e->secuencia,
            'correlacion_id' => $e->correlacion_id,
            'modulo' => $e->modulo,
            'accion' => $e->accion,
            'tipo_entidad' => $e->tipo_entidad,
            'entidad_id' => $e->entidad_id,
            'resultado' => $e->resultado,
            'actor_user_id' => $e->actor_user_id,
            'registrado_at' => $e->registrado_at?->toIso8601String(),
            'cambio' => $this->enmascararCambio($e->cambio ?? []),
            'evento_m11_ref' => $e->evento_m11_ref,
        ];
    }

    /**
     * @param  array<string, mixed>  $cambio
     * @return array<string, mixed>
     */
    private function enmascararCambio(array $cambio): array
    {
        foreach (['run', 'RUN', 'ip', 'IP', 'ip_origen', 'password', 'token', 'archivo', 'contenido'] as $clave) {
            unset($cambio[$clave]);
        }
        array_walk_recursive($cambio, function (&$valor, $clave) {
            if (is_string($clave) && preg_match('/(run|ip|password|token)/i', $clave)) {
                $valor = '[omitido]';
            }
        });

        return $cambio;
    }
}