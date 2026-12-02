<?php

namespace App\Services\M15;

use App\Models\M11MutacionIdempotencia;
use App\Models\M15Notificacion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M15SocioNotificacionesService
{
    private const ACCION_LECTURAS_LOTE = 'M15_LECTURAS_LOTE';

    private const RECURSO_NOTIF = 'socio_notificaciones';

    private const MAX_PER_PAGE = 100;

    public function __construct(
        private readonly M15DestinoAutorizadoResolver $destinos,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function listar(User $user, ?bool $leida, int $page, int $perPage): array
    {
        $perPage = min(max($perPage, 1), self::MAX_PER_PAGE);
        $q = M15Notificacion::query()
            ->where('destinatario_id', $user->id)
            ->where('contexto', 'socio')
            ->whereNull('suprimida_at')
            ->orderByDesc('creada_at');

        if ($leida === true) {
            $q->whereNotNull('leida_at');
        } elseif ($leida === false) {
            $q->whereNull('leida_at');
        }

        $paginator = $q->paginate($perPage, ['*'], 'page', $page);
        $visible = [];
        foreach ($paginator->items() as /** @var M15Notificacion $n */ $n) {
            if (! $this->visibleParaUsuario($user, $n)) {
                continue;
            }
            $visible[] = $this->proyectar($user, $n);
        }

        $sinLeer = $this->contarSinLeer($user);

        return [
            'status' => 200,
            'body' => [
                'data' => $visible,
                'meta' => [
                    'sin_leer' => $sinLeer,
                    'per_page' => $perPage,
                    'current_page' => $paginator->currentPage(),
                    'total' => count($visible),
                ],
                'links' => [
                    'next' => $paginator->hasMorePages() ? $paginator->currentPage() + 1 : null,
                ],
            ],
        ];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function marcarLectura(User $user, string $publicId): array
    {
        $n = M15Notificacion::query()->where('public_id', $publicId)->first();
        if ($n === null || (int) $n->destinatario_id !== (int) $user->id) {
            throw new HttpException(404);
        }
        if (! $this->visibleParaUsuario($user, $n)) {
            throw new HttpException(404);
        }

        if ($n->leida_at === null) {
            $n->leida_at = now('UTC');
            $n->save();
        }

        return [
            'status' => 200,
            'body' => [
                'data' => $this->proyectar($user, $n->fresh()),
                'meta' => ['sin_leer' => $this->contarSinLeer($user)],
            ],
        ];
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function marcarLecturasLote(User $user, string $idempotencyKey): array
    {
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $user->id)
            ->where('accion', self::ACCION_LECTURAS_LOTE)
            ->where('recurso_tipo', self::RECURSO_NOTIF)
            ->where('recurso_id', 0)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $corte = now('UTC');

        $body = DB::transaction(function () use ($user, $corte, $clave) {
            $marcadas = 0;
            $items = M15Notificacion::query()
                ->where('destinatario_id', $user->id)
                ->where('contexto', 'socio')
                ->whereNull('suprimida_at')
                ->whereNull('leida_at')
                ->where('creada_at', '<=', $corte)
                ->lockForUpdate()
                ->get();

            foreach ($items as $n) {
                if (! $this->visibleParaUsuario($user, $n)) {
                    continue;
                }
                $n->leida_at = $corte;
                $n->save();
                $marcadas++;
            }

            $resultado = [
                'data' => ['marcadas' => $marcadas, 'corte_at' => $corte->toIso8601String()],
                'meta' => ['sin_leer' => $this->contarSinLeer($user)],
            ];

            M11MutacionIdempotencia::query()->create([
                'clave' => $clave,
                'actor_id' => $user->id,
                'accion' => self::ACCION_LECTURAS_LOTE,
                'recurso_tipo' => self::RECURSO_NOTIF,
                'recurso_id' => 0,
                'http_status' => 200,
                'resultado' => $resultado,
            ]);

            return $resultado;
        });

        return ['status' => 200, 'body' => $body];
    }

    public function contarSinLeer(User $user): int
    {
        $items = M15Notificacion::query()
            ->where('destinatario_id', $user->id)
            ->where('contexto', 'socio')
            ->whereNull('suprimida_at')
            ->whereNull('leida_at')
            ->get();

        $n = 0;
        foreach ($items as $item) {
            if ($this->visibleParaUsuario($user, $item)) {
                $n++;
            }
        }

        return $n;
    }

    private function visibleParaUsuario(User $user, M15Notificacion $n): bool
    {
        if ((int) $n->destinatario_id !== (int) $user->id) {
            return false;
        }
        if ($n->suprimida_at !== null) {
            return false;
        }
        $dest = $this->destinos->resolver($user, $n->destino_ruta, $n->destino_ref);
        if (! $dest['disponible']) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectar(User $user, M15Notificacion $n): array
    {
        $dest = $this->destinos->resolver($user, $n->destino_ruta, $n->destino_ref);

        return [
            'id' => $n->public_id,
            'titulo' => $n->titulo,
            'creada_at' => $n->creada_at?->toIso8601String(),
            'leida_at' => $n->leida_at?->toIso8601String(),
            'destino' => [
                'ruta' => $dest['ruta'],
                'ref' => $dest['ref'],
                'path' => $dest['disponible'] ? $dest['path'] : null,
                'disponible' => $dest['disponible'],
            ],
        ];
    }
}