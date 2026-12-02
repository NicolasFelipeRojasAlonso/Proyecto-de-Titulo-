<?php

namespace App\Services\M15;

use App\Enums\AlcanceM11;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;

final class M15BandejaAntiguedadService
{
    public function __construct(
        private readonly M15AccesoAlertasM11 $acceso,
        private readonly M15AntiguedadExpedienteCatalogo $catalogo,
        private readonly AutorizacionCapacidadM11 $autorizacion,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function listar(
        User $actor,
        ?string $tipo,
        ?string $estado,
        ?string $nivel,
        int $page,
        int $perPage,
    ): array {
        $this->acceso->puedeConsultarBandeja($actor);
        $perPage = min(max($perPage, 1), 100);
        $politicaActiva = $this->catalogo->politicaActiva();

        $filas = [];
        foreach ($this->catalogo->listarPendientes() as $exp) {
            if (! $this->puedeVerTipo($actor, $exp['tipo'])) {
                continue;
            }
            $filas[] = [
                'tipo' => $exp['tipo'],
                'folio' => $exp['folio'],
                'estado' => $exp['estado'],
                'dias_pendientes' => $exp['dias_pendientes'],
                'antiguedad_disponible' => $exp['antiguedad_disponible'],
                'nivel' => $exp['nivel'],
                'nivel_texto' => $exp['nivel_texto'],
                'inicio_ciclo_at' => $exp['inicio_ciclo_at']?->toIso8601String(),
                'destino' => [
                    'ruta' => $exp['destino_ruta'],
                    'ref' => $exp['destino_ref'],
                    'path' => $exp['destino_path'],
                ],
            ];
        }

        $filas = $this->aplicarFiltros($filas, $tipo, $estado, $nivel);
        usort($filas, static function (array $a, array $b) {
            $da = $a['dias_pendientes'] ?? -1;
            $db = $b['dias_pendientes'] ?? -1;
            if ($da === $db) {
                return strcmp($a['folio'], $b['folio']);
            }

            return $db <=> $da;
        });

        $total = count($filas);
        $offset = ($page - 1) * $perPage;
        $slice = array_slice($filas, $offset, $perPage);

        return [
            'status' => 200,
            'body' => [
                'data' => $slice,
                'meta' => [
                    'total_expedientes' => $total,
                    'per_page' => $perPage,
                    'current_page' => $page,
                    'politica_antiguedad_vigente' => $politicaActiva,
                    'actualizado_al_consultar' => now('UTC')->toIso8601String(),
                ],
                'links' => ['next' => $offset + $perPage < $total ? $page + 1 : null],
            ],
        ];
    }

    private function puedeVerTipo(User $user, string $tipo): bool
    {
        return match (strtoupper($tipo)) {
            'SALUD' => $this->autorizacion->autorizar($user, 'reembolsos.solicitud.revisar', AlcanceM11::Comite)
                || $this->autorizacion->autorizar($user, 'reembolsos.solicitud.revisar', AlcanceM11::Global),
            'BENEFICIO' => $this->autorizacion->autorizar($user, 'beneficios.solicitud.revisar', AlcanceM11::Comite)
                || $this->autorizacion->autorizar($user, 'beneficios.solicitud.revisar', AlcanceM11::Global),
            'INCORPORACION' => $this->autorizacion->autorizar($user, 'incorporaciones.solicitud.revisar', AlcanceM11::Comite)
                || $this->autorizacion->autorizar($user, 'incorporaciones.solicitud.revisar', AlcanceM11::Global),
            default => false,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private function aplicarFiltros(array $filas, ?string $tipo, ?string $estado, ?string $nivel): array
    {
        if ($tipo !== null && $tipo !== '') {
            $t = strtoupper($tipo);
            $filas = array_values(array_filter($filas, static fn (array $f) => $f['tipo'] === $t));
        }
        if ($estado !== null && $estado !== '') {
            $filas = array_values(array_filter($filas, static fn (array $f) => $f['estado'] === strtolower($estado)));
        }
        if ($nivel !== null && $nivel !== '') {
            if ($nivel === 'SIN_NIVEL') {
                $filas = array_values(array_filter($filas, static fn (array $f) => $f['nivel'] === null && $f['antiguedad_disponible']));
            } else {
                $filas = array_values(array_filter($filas, static fn (array $f) => $f['nivel'] === strtoupper($nivel)));
            }
        }

        return $filas;
    }
}