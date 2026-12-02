<?php

namespace App\Services\M15;

use App\Enums\EstadoIncorporacion;
use App\Enums\EstadoSolicitud;
use App\Models\BeneficioSolicitud;
use App\Models\Solicitud;
use App\Models\SolicitudIncorporacion;

/**
 * Catálogo interno de expedientes pendientes con antigüedad (reutilizado por bandeja A01 y escalaciones).
 */
final class M15AntiguedadExpedienteCatalogo
{
    public function __construct(
        private readonly M15CicloRevisionResolver $ciclos,
        private readonly M15DiasCivilesChileService $dias,
        private readonly M15UmbralesAntiguedadService $umbrales,
    ) {}

    public function politicaActiva(): bool
    {
        return $this->umbrales->politicaPublicada();
    }

    public function politicaRf20Version(): ?int
    {
        return $this->umbrales->versionPublicadaRf20();
    }

    /**
     * @return list<array{
     *   tipo: string,
     *   entidad_id: int,
     *   folio: string,
     *   estado: string,
     *   dias_pendientes: int|null,
     *   nivel: string|null,
     *   nivel_texto: string,
     *   antiguedad_disponible: bool,
     *   inicio_ciclo_at: ?\Carbon\CarbonInterface,
     *   destino_ruta: string,
     *   destino_ref: string,
     *   destino_path: string,
     * }>
     */
    public function listarPendientes(): array
    {
        $politicaActiva = $this->politicaActiva();
        $filas = [];
        foreach (Solicitud::query()->whereIn('estado', [EstadoSolicitud::Pendiente, EstadoSolicitud::EnRevision])->orderBy('id')->cursor() as $s) {
            $filas[] = $this->proyectarSalud($s, $politicaActiva);
        }
        foreach (BeneficioSolicitud::query()->whereIn('estado', ['PENDIENTE', 'EN_REVISION'])->orderBy('id')->cursor() as $s) {
            $filas[] = $this->proyectarBeneficio($s, $politicaActiva);
        }
        foreach (SolicitudIncorporacion::query()->where('estado', EstadoIncorporacion::Pendiente)->orderBy('id')->cursor() as $s) {
            $filas[] = $this->proyectarIncorporacion($s, $politicaActiva);
        }

        return $filas;
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarSalud(Solicitud $s, bool $politicaActiva): array
    {
        $inicio = $this->ciclos->inicioCicloSalud($s);

        return $this->proyectar('SALUD', (int) $s->id, $s->folio, $s->estado->value, $inicio, $politicaActiva, 'directorio.reembolsos.detalle', '/directorio/solicitudes/'.$s->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarBeneficio(BeneficioSolicitud $s, bool $politicaActiva): array
    {
        $inicio = $this->ciclos->inicioCicloBeneficio($s);
        $folio = $s->folio ?? 'BEN-'.$s->id;

        return $this->proyectar('BENEFICIO', (int) $s->id, $folio, strtolower($s->estado), $inicio, $politicaActiva, 'directorio.beneficios.detalle', '/directorio/beneficios/'.$s->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectarIncorporacion(SolicitudIncorporacion $s, bool $politicaActiva): array
    {
        $inicio = $this->ciclos->inicioCicloIncorporacion($s);

        return $this->proyectar('INCORPORACION', (int) $s->id, $s->folio, $s->estado->value, $inicio, $politicaActiva, 'directorio.incorporaciones.detalle', '/directorio/incorporaciones/'.$s->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function proyectar(
        string $tipo,
        int $entidadId,
        string $folio,
        string $estado,
        ?\Carbon\CarbonInterface $inicio,
        bool $politicaActiva,
        string $destinoRuta,
        string $destinoPath,
    ): array {
        $dias = $this->dias->diasTranscurridos($inicio);
        $nivelInfo = $dias !== null ? $this->umbrales->nivelPorDias($dias, $politicaActiva) : ['nivel' => null, 'etiqueta' => null, 'nivel_texto' => null];

        return [
            'tipo' => $tipo,
            'entidad_id' => $entidadId,
            'folio' => $folio,
            'estado' => $estado,
            'dias_pendientes' => $dias,
            'antiguedad_disponible' => $dias !== null,
            'nivel' => $nivelInfo['nivel'],
            'nivel_texto' => $dias === null ? 'Antigüedad no disponible' : ($nivelInfo['nivel_texto'] ?? 'Sin nivel'),
            'inicio_ciclo_at' => $inicio,
            'destino_ruta' => $destinoRuta,
            'destino_ref' => (string) $entidadId,
            'destino_path' => $destinoPath,
        ];
    }
}