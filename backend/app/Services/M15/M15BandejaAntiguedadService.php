<?php

namespace App\Services\M15;

use App\Enums\AlcanceM11;
use App\Enums\EstadoIncorporacion;
use App\Enums\EstadoSolicitud;
use App\Models\BeneficioSolicitud;
use App\Models\Solicitud;
use App\Models\SolicitudIncorporacion;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
final class M15BandejaAntiguedadService
{
    public function __construct(
        private readonly M15AccesoAlertasM11 $acceso,
        private readonly M15CicloRevisionResolver $ciclos,
        private readonly M15DiasCivilesChileService $dias,
        private readonly M15UmbralesAntiguedadService $umbrales,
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
        $politicaActiva = $this->umbrales->politicaPublicada();

        $filas = [];
        foreach ($this->candidatosSalud() as $s) {
            if (! $this->puedeVerSalud($actor)) {
                continue;
            }
            $fila = $this->proyectarSalud($s, $politicaActiva);
            if ($fila !== null) {
                $filas[] = $fila;
            }
        }
        foreach ($this->candidatosBeneficio() as $s) {
            if (! $this->puedeVerBeneficio($actor)) {
                continue;
            }
            $fila = $this->proyectarBeneficio($s, $politicaActiva);
            if ($fila !== null) {
                $filas[] = $fila;
            }
        }
        foreach ($this->candidatosIncorporacion() as $s) {
            if (! $this->puedeVerIncorporacion($actor)) {
                continue;
            }
            $fila = $this->proyectarIncorporacion($s, $politicaActiva);
            if ($fila !== null) {
                $filas[] = $fila;
            }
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

    private function puedeVerSalud(User $user): bool
    {
        return $this->autorizacion->autorizar($user, 'reembolsos.solicitud.revisar', AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, 'reembolsos.solicitud.revisar', AlcanceM11::Global);
    }

    private function puedeVerBeneficio(User $user): bool
    {
        return $this->autorizacion->autorizar($user, 'beneficios.solicitud.revisar', AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, 'beneficios.solicitud.revisar', AlcanceM11::Global);
    }

    private function puedeVerIncorporacion(User $user): bool
    {
        return $this->autorizacion->autorizar($user, 'incorporaciones.solicitud.revisar', AlcanceM11::Comite)
            || $this->autorizacion->autorizar($user, 'incorporaciones.solicitud.revisar', AlcanceM11::Global);
    }

    /** @return \Illuminate\Support\Collection<int, Solicitud> */
    private function candidatosSalud()
    {
        return Solicitud::query()
            ->whereIn('estado', [EstadoSolicitud::Pendiente, EstadoSolicitud::EnRevision])
            ->orderBy('id')
            ->get();
    }

    /** @return \Illuminate\Support\Collection<int, BeneficioSolicitud> */
    private function candidatosBeneficio()
    {
        return BeneficioSolicitud::query()
            ->whereIn('estado', ['PENDIENTE', 'EN_REVISION'])
            ->orderBy('id')
            ->get();
    }

    /** @return \Illuminate\Support\Collection<int, SolicitudIncorporacion> */
    private function candidatosIncorporacion()
    {
        return SolicitudIncorporacion::query()
            ->where('estado', EstadoIncorporacion::Pendiente)
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function proyectarSalud(Solicitud $s, bool $politicaActiva): ?array
    {
        $inicio = $this->ciclos->inicioCicloSalud($s);
        $dias = $this->dias->diasTranscurridos($inicio);
        $nivelInfo = $dias !== null ? $this->umbrales->nivelPorDias($dias, $politicaActiva) : ['nivel' => null, 'etiqueta' => null, 'nivel_texto' => null];

        return [
            'tipo' => 'SALUD',
            'folio' => $s->folio,
            'estado' => $s->estado->value,
            'dias_pendientes' => $dias,
            'antiguedad_disponible' => $dias !== null,
            'nivel' => $nivelInfo['nivel'],
            'nivel_texto' => $dias === null ? 'Antigüedad no disponible' : ($nivelInfo['nivel_texto'] ?? 'Sin nivel'),
            'inicio_ciclo_at' => $inicio?->toIso8601String(),
            'destino' => [
                'ruta' => 'directorio.reembolsos.detalle',
                'ref' => (string) $s->id,
                'path' => '/directorio/solicitudes/'.$s->id,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function proyectarBeneficio(BeneficioSolicitud $s, bool $politicaActiva): ?array
    {
        $inicio = $this->ciclos->inicioCicloBeneficio($s);
        $dias = $this->dias->diasTranscurridos($inicio);
        $nivelInfo = $dias !== null ? $this->umbrales->nivelPorDias($dias, $politicaActiva) : ['nivel' => null, 'etiqueta' => null, 'nivel_texto' => null];

        return [
            'tipo' => 'BENEFICIO',
            'folio' => $s->folio ?? 'BEN-'.$s->id,
            'estado' => strtolower($s->estado),
            'dias_pendientes' => $dias,
            'antiguedad_disponible' => $dias !== null,
            'nivel' => $nivelInfo['nivel'],
            'nivel_texto' => $dias === null ? 'Antigüedad no disponible' : ($nivelInfo['nivel_texto'] ?? 'Sin nivel'),
            'inicio_ciclo_at' => $inicio?->toIso8601String(),
            'destino' => [
                'ruta' => 'directorio.beneficios.detalle',
                'ref' => (string) $s->id,
                'path' => '/directorio/beneficios/'.$s->id,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function proyectarIncorporacion(SolicitudIncorporacion $s, bool $politicaActiva): ?array
    {
        $inicio = $this->ciclos->inicioCicloIncorporacion($s);
        $dias = $this->dias->diasTranscurridos($inicio);
        $nivelInfo = $dias !== null ? $this->umbrales->nivelPorDias($dias, $politicaActiva) : ['nivel' => null, 'etiqueta' => null, 'nivel_texto' => null];

        return [
            'tipo' => 'INCORPORACION',
            'folio' => $s->folio,
            'estado' => $s->estado->value,
            'dias_pendientes' => $dias,
            'antiguedad_disponible' => $dias !== null,
            'nivel' => $nivelInfo['nivel'],
            'nivel_texto' => $dias === null ? 'Antigüedad no disponible' : ($nivelInfo['nivel_texto'] ?? 'Sin nivel'),
            'inicio_ciclo_at' => $inicio?->toIso8601String(),
            'destino' => [
                'ruta' => 'directorio.incorporaciones.detalle',
                'ref' => (string) $s->id,
                'path' => '/directorio/incorporaciones/'.$s->id,
            ],
        ];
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