<?php

namespace App\Services\M03;

use App\Exceptions\M11ConflictoException;
use App\Models\CargaFamiliar;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M03DirectorioCargaVigenciaService
{
    public function __construct(
        private readonly M03Pv01VigenciaSinteticaPolicy $pv01,
        private readonly M03AccesoM11 $acceso,
        private readonly ConsultaVigenciaCargaFamiliarService $consulta,
        private readonly M03CargaVigenciaAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @return array{data: array<string, mixed>}
     */
    public function consultarVigencia(User $actor, int $socioId, int $cargaId, string $fecha): array
    {
        $this->acceso->puedeConsultarVigencia($actor);
        $carga = $this->obligarCarga($socioId, $cargaId);

        return ['data' => $this->consulta->vigenciaEnFecha($carga, $fecha)];
    }

    /**
     * @return array{data: array{carga_id: int, revision_identidad: int, estado: string, intervalos: list<mixed>, resoluciones: list<mixed>}}
     */
    public function historialAutorizado(User $actor, int $socioId, int $cargaId): array
    {
        $this->acceso->puedeConsultarVigencia($actor);
        $carga = $this->obligarCarga($socioId, $cargaId);

        return [
            'data' => [
                'carga_id' => (int) $carga->id,
                'revision_identidad' => (int) $carga->revision_identidad,
                'estado' => (string) $carga->estado,
                'intervalos' => $this->consulta->intervalos($carga),
                'resoluciones' => $this->consulta->resolucionesAutorizadas((int) $carga->id),
                'identidades' => DB::table('carga_identidades')
                    ->where('carga_id', $carga->id)
                    ->orderBy('version')
                    ->get(['version', 'run_normalizado', 'acto_ref', 'created_at'])
                    ->map(fn ($f) => [
                        'version' => (int) $f->version,
                        'run_normalizado' => (string) $f->run_normalizado,
                        'acto_ref' => (string) $f->acto_ref,
                        'created_at' => (string) $f->created_at,
                    ])
                    ->all(),
            ],
        ];
    }

    /**
     * @param  array{
     *   revision_carga_esperada: int,
     *   fecha_efectiva: string,
     *   causal: string,
     *   evidencia_privada: array{referencia: string}
     * }  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function registrarBaja(User $actor, int $socioId, int $cargaId, array $payload, string $idempotencyKey): array
    {
        return $this->registrarCambio($actor, $socioId, $cargaId, 'BAJA', $payload, $idempotencyKey);
    }

    /**
     * @param  array{
     *   revision_carga_esperada: int,
     *   fecha_efectiva: string,
     *   causal: string,
     *   evidencia_privada: array{referencia: string}
     * }  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function registrarReactivacion(User $actor, int $socioId, int $cargaId, array $payload, string $idempotencyKey): array
    {
        return $this->registrarCambio($actor, $socioId, $cargaId, 'REACTIVACION', $payload, $idempotencyKey);
    }

    /**
     * @param  array{
     *   revision_carga_esperada: int,
     *   fecha_efectiva: string,
     *   causal: string,
     *   evidencia_privada: array{referencia: string}
     * }  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    private function registrarCambio(
        User $actor,
        int $socioId,
        int $cargaId,
        string $tipo,
        array $payload,
        string $clave,
    ): array {
        $this->acceso->puedeResolverVigencia($actor);
        if (! $this->pv01->habilitada()) {
            throw new HttpException(503, 'PV-M03-01 vigencia sintética no habilitada.');
        }

        $fechaEfectiva = trim($payload['fecha_efectiva']);
        $causal = trim($payload['causal']);
        $revisionEsp = (int) $payload['revision_carga_esperada'];
        $evidencia = $payload['evidencia_privada']['referencia'] ?? '';
        if ($causal === '' || strlen($causal) < 8) {
            throw new HttpException(422, 'La causal debe tener al menos 8 caracteres.');
        }
        if ($evidencia === '') {
            throw new HttpException(422, 'Evidencia privada obligatoria.');
        }

        return DB::transaction(function () use ($actor, $socioId, $cargaId, $tipo, $fechaEfectiva, $causal, $revisionEsp, $evidencia, $clave) {
            /** @var CargaFamiliar $carga */
            $carga = CargaFamiliar::query()->where('socio_id', $socioId)->lockForUpdate()->find($cargaId);
            if ($carga === null) {
                throw new HttpException(404);
            }
            if ((int) $carga->revision_identidad !== $revisionEsp) {
                throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión de la carga no coincide.');
            }

            if ($tipo === 'BAJA') {
                $this->aplicarBaja($carga, $fechaEfectiva);
            } else {
                $this->aplicarReactivacion($carga, $fechaEfectiva);
            }

            $carga->revision_identidad = (int) $carga->revision_identidad + 1;
            $carga->save();

            $resolucionRef = hash('sha256', 'M03|'.$tipo.'|'.$carga->id.'|'.$clave);
            $resolucionId = DB::table('carga_familiar_resoluciones')->insertGetId([
                'carga_id' => $carga->id,
                'socio_id' => $socioId,
                'tipo' => $tipo,
                'estado' => 'CONFIRMADA',
                'fecha_efectiva' => $fechaEfectiva,
                'causal' => $causal,
                'evidencia_privada' => encrypt(['referencia' => $evidencia]),
                'revision_carga' => $revisionEsp,
                'resolucion_ref' => $resolucionRef,
                'actor_id' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $operacionId = hash('sha256', 'M03|RESOLUCION|'.$resolucionId);
            $this->auditoria->registrar(
                $tipo === 'BAJA' ? 'CARGA_BAJA_CONFIRMADA' : 'CARGA_REACTIVACION_CONFIRMADA',
                $actor->id,
                [
                    'carga_id' => $carga->id,
                    'socio_id' => $socioId,
                    'fecha_efectiva' => $fechaEfectiva,
                    'resolucion_id' => $resolucionId,
                ],
                (string) $carga->id,
                $operacionId,
            );

            $vigencia = $this->consulta->vigenciaEnFecha($carga, $fechaEfectiva);

            return [
                'status' => 200,
                'body' => [
                    'data' => [
                        'resolucion_id' => (int) $resolucionId,
                        'tipo' => $tipo,
                        'carga_id' => (int) $carga->id,
                        'estado_carga' => $carga->estado,
                        'revision_identidad' => (int) $carga->revision_identidad,
                        'vigencia_en_fecha_efectiva' => $vigencia,
                    ],
                ],
            ];
        });
    }

    private function aplicarBaja(CargaFamiliar $carga, string $fechaEfectiva): void
    {
        if ($carga->estado === 'baja') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'La carga ya está de baja.');
        }

        $this->asegurarIntervaloInicial($carga);

        $abierto = DB::table('carga_familiar_vigencias')
            ->where('carga_id', $carga->id)
            ->whereNull('hasta_exclusivo')
            ->orderByDesc('desde')
            ->first();
        if ($abierto === null) {
            throw new HttpException(422, 'No hay intervalo vigente abierto para cerrar.');
        }
        if ($fechaEfectiva < (string) $abierto->desde) {
            throw new HttpException(422, 'La fecha efectiva de baja es anterior al inicio del intervalo.');
        }

        DB::table('carga_familiar_vigencias')
            ->where('id', $abierto->id)
            ->update([
                'hasta_exclusivo' => $fechaEfectiva,
                'updated_at' => now(),
            ]);

        $carga->estado = 'baja';
    }

    private function aplicarReactivacion(CargaFamiliar $carga, string $fechaEfectiva): void
    {
        if ($carga->estado !== 'baja') {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo se puede reactivar una carga de baja.');
        }

        $ultimo = DB::table('carga_familiar_vigencias')
            ->where('carga_id', $carga->id)
            ->orderByDesc('desde')
            ->first();
        if ($ultimo === null) {
            throw new HttpException(422, 'Sin historial de vigencia para reactivar.');
        }
        $cierre = $ultimo->hasta_exclusivo !== null ? (string) $ultimo->hasta_exclusivo : null;
        if ($cierre !== null && $fechaEfectiva < $cierre) {
            throw new HttpException(422, 'La reactivación debe ser en o después del término exclusivo de la baja.');
        }

        DB::table('carga_familiar_vigencias')->insert([
            'carga_id' => $carga->id,
            'desde' => $fechaEfectiva,
            'hasta_exclusivo' => null,
            'fuente' => 'M03_SYNTH',
            'resolucion_ref' => null,
            'identidad_version_id' => $carga->revision_identidad + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $carga->estado = 'vigente';
    }

    private function asegurarIntervaloInicial(CargaFamiliar $carga): void
    {
        $existe = DB::table('carga_familiar_vigencias')->where('carga_id', $carga->id)->exists();
        if ($existe) {
            return;
        }
        $socio = Socio::query()->find($carga->socio_id);
        $desde = $socio?->fecha_ingreso?->toDateString() ?? '2020-01-01';
        DB::table('carga_familiar_vigencias')->insert([
            'carga_id' => $carga->id,
            'desde' => $desde,
            'hasta_exclusivo' => null,
            'fuente' => 'M03_SYNTH',
            'resolucion_ref' => 'INICIO_SINTETICO',
            'identidad_version_id' => (int) $carga->revision_identidad,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function registrarRechazoPropuesta(
        User $actor,
        int $socioId,
        int $cargaId,
        int $revisionEsperada,
        string $causal,
        ?int $resolucionPendienteId = null,
    ): array {
        $this->acceso->puedeResolverVigencia($actor);
        $carga = $this->obligarCarga($socioId, $cargaId);
        if ((int) $carga->revision_identidad !== $revisionEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión de la carga no coincide.');
        }
        $vigenciaAntes = $this->consulta->vigenciaEnFecha($carga, now()->toDateString());

        if ($resolucionPendienteId !== null) {
            $pendiente = DB::table('carga_familiar_resoluciones')
                ->where('id', $resolucionPendienteId)
                ->where('carga_id', $carga->id)
                ->where('estado', 'PENDIENTE')
                ->first();
            if ($pendiente === null) {
                throw new HttpException(404, 'Propuesta pendiente no encontrada.');
            }
            if ((int) $pendiente->revision_carga !== $revisionEsperada) {
                throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión de la carga no coincide.');
            }
            DB::table('carga_familiar_resoluciones')
                ->where('id', $resolucionPendienteId)
                ->update([
                    'estado' => 'RECHAZADA',
                    'causal' => $causal,
                    'actor_id' => $actor->id,
                    'updated_at' => now(),
                ]);
            $resolucionId = $resolucionPendienteId;
        } else {
            $resolucionId = DB::table('carga_familiar_resoluciones')->insertGetId([
                'carga_id' => $carga->id,
                'socio_id' => $socioId,
                'tipo' => 'CAMBIO_PROPUESTO',
                'estado' => 'RECHAZADA',
                'fecha_efectiva' => now()->toDateString(),
                'causal' => $causal,
                'evidencia_privada' => null,
                'revision_carga' => $revisionEsperada,
                'resolucion_ref' => hash('sha256', 'M03|RECHAZO|'.$carga->id.'|'.uniqid()),
                'actor_id' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $this->auditoria->registrar('CARGA_CAMBIO_RECHAZADO', $actor->id, [
            'carga_id' => $carga->id,
            'resolucion_id' => $resolucionId,
        ], (string) $carga->id, hash('sha256', 'M03|RECHAZO|'.$resolucionId));

        return [
            'data' => [
                'resolucion_id' => (int) $resolucionId,
                'estado' => 'RECHAZADA',
                'revision_identidad' => (int) $carga->fresh()->revision_identidad,
                'vigencia_conservada' => $vigenciaAntes,
            ],
        ];
    }

    private function obligarCarga(int $socioId, int $cargaId): CargaFamiliar
    {
        $carga = CargaFamiliar::query()->where('socio_id', $socioId)->find($cargaId);
        if ($carga === null) {
            throw new HttpException(404);
        }

        return $carga;
    }
}