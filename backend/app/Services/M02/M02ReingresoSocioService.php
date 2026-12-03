<?php

namespace App\Services\M02;

use App\Exceptions\M11ConflictoException;
use App\Models\Socio;
use App\Models\User;
use App\Services\Reembolso\ReglasReembolso;
use App\Support\RunChileno;
use Carbon\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Reingreso de socio (M02 SOC-05 · pp. 9–10 impresas).
 */
final class M02ReingresoSocioService
{
    public function __construct(
        private readonly M02SocioAfiliacionIntervaloService $intervalos,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function ejecutar(
        User $actor,
        Socio $socio,
        string $runCotejo,
        int $userIdCotejo,
        string $fechaEfectiva,
        string $resolucionRef,
        bool $confirmacionResolucion,
        string $idempotencyKey,
    ): array {
        if (! Config::get('bienestar.m02.pv_reingreso_sintetico', true)) {
            throw new HttpException(503, 'Reingreso M02 sintético no habilitado (productivo pendiente).');
        }

        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }
        if (! $confirmacionResolucion) {
            throw new HttpException(422, 'Debe confirmar resolución autorizada de reingreso.');
        }
        $resolucionRef = trim($resolucionRef);
        if (strlen($resolucionRef) < 4) {
            throw new HttpException(422, 'resolucion_ref inválida.');
        }

        $runNorm = RunChileno::normalizar($runCotejo);
        if (! RunChileno::valido($runNorm)) {
            throw new HttpException(422, 'RUN de cotejo inválido.');
        }

        $efectiva = Carbon::parse($fechaEfectiva)->startOfDay();

        $previo = DB::table('m02_reingreso_idempotencia')->where('clave', $clave)->first();
        if ($previo !== null) {
            if ((int) $previo->socio_id !== (int) $socio->id) {
                throw new M11ConflictoException(
                    'IDEMPOTENCIA_EN_USO',
                    'La clave de idempotencia ya está asociada a otro socio.',
                );
            }

            return [
                'status' => 200,
                'body' => [
                    'data' => json_decode((string) $previo->resultado, true),
                    'meta' => ['idempotente' => true],
                ],
            ];
        }

        return DB::transaction(function () use (
            $actor,
            $socio,
            $runNorm,
            $userIdCotejo,
            $efectiva,
            $resolucionRef,
            $clave,
        ) {
            $bloqueado = Socio::query()->whereKey($socio->id)->lockForUpdate()->firstOrFail();

            if (RunChileno::normalizar((string) $bloqueado->run) !== $runNorm) {
                throw new M11ConflictoException(
                    'IDENTIDAD_NO_COINCIDE',
                    'El RUN de cotejo no coincide con el socio.',
                );
            }
            if ((int) $bloqueado->user_id !== $userIdCotejo) {
                throw new M11ConflictoException(
                    'IDENTIDAD_NO_COINCIDE',
                    'La cuenta de usuario no coincide con el socio.',
                );
            }

            $this->validarAntecedentesCarencia($bloqueado, $efectiva);

            if ($bloqueado->fecha_cese === null) {
                $abierto = DB::table('socio_afiliacion_vigencias')
                    ->where('socio_id', $bloqueado->id)
                    ->whereNull('hasta_exclusivo')
                    ->exists();
                if (! $abierto && Carbon::parse($bloqueado->fecha_ingreso->toDateString())->lte($efectiva)) {
                    throw new M11ConflictoException(
                        'VIGENTE_SIN_CESE',
                        'No puede reingresar un socio sin cese o intervalo cerrado previo.',
                    );
                }
            }

            $ceseAnterior = $bloqueado->fecha_cese
                ? Carbon::parse($bloqueado->fecha_cese->toDateString())->startOfDay()
                : $this->ultimoCeseDesdeIntervalos($bloqueado->id);

            if ($ceseAnterior !== null && $efectiva->lt($ceseAnterior)) {
                throw new HttpException(422, 'fecha_efectiva no puede ser anterior al cese.');
            }

            $consulta = app(M02ConsultaAfiliacionService::class);
            $diaAntes = $efectiva->copy()->subDay()->toDateString();
            if ($ceseAnterior === null || $efectiva->gt($ceseAnterior)) {
                $pre = $consulta->vigenciaEnFecha($bloqueado, $diaAntes);
                if ($pre['acreditada'] && $ceseAnterior === null) {
                    throw new M11ConflictoException(
                        'VIGENTE_SIN_CESE',
                        'El socio figuraba vigente antes de la fecha de reingreso.',
                    );
                }
            }

            $this->materializarHistoriaSiFalta($bloqueado, $efectiva);

            $version = (int) DB::table('socio_afiliacion_vigencias')
                ->where('socio_id', $bloqueado->id)
                ->max('version') + 1;
            if ($version < 2) {
                $version = 2;
            }

            $this->intervalos->cerrarIntervalosAbiertos($bloqueado, $efectiva->toDateString());

            $intervaloId = $this->intervalos->registrarIntervalo(
                $bloqueado,
                $efectiva->toDateString(),
                null,
                'M02_REINGRESO',
                $version,
                $resolucionRef,
            );

            [$habilitacion, $carenciaModo] = $this->calcularHabilitacion($bloqueado, $efectiva, $ceseAnterior);

            $bloqueado->update([
                'fecha_ingreso' => $efectiva->toDateString(),
                'fecha_cese' => null,
                'fecha_habilitacion_beneficios' => $habilitacion->toDateString(),
            ]);

            $payload = [
                'socio_id' => (int) $bloqueado->id,
                'intervalo_id' => $intervaloId,
                'vigencia_version' => $version,
                'fecha_efectiva' => $efectiva->toDateString(),
                'fecha_habilitacion_beneficios' => $habilitacion->toDateString(),
                'resolucion_ref' => $resolucionRef,
                'carencia_modo' => $carenciaModo,
                'actor_id' => (int) $actor->id,
            ];

            DB::table('m02_reingreso_idempotencia')->insert([
                'clave' => $clave,
                'socio_id' => $bloqueado->id,
                'intervalo_id' => $intervaloId,
                'resultado' => json_encode($payload, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'status' => 201,
                'body' => [
                    'data' => $payload,
                    'meta' => ['idempotente' => false],
                ],
            ];
        });
    }

    private function validarAntecedentesCarencia(Socio $socio, Carbon $efectiva): void
    {
        if (! Config::get('bienestar.m02.reingreso_exige_historia_certificada', false)) {
            return;
        }

        $cert = DB::table('m02_vigencias_certificadas')
            ->where('socio_id', $socio->id)
            ->where('certificado_historico', true)
            ->exists();

        if ($cert) {
            return;
        }

        $modo = (string) Config::get('bienestar.m02.reingreso_carencia_modo', 'reinicio_completo');
        if ($modo === 'continuidad_acreditada') {
            throw new M11ConflictoException(
                'REVISION_REQUERIDA',
                'Antecedentes insuficientes para determinar continuidad de carencia.',
            );
        }

        unset($efectiva);
    }

    private function tieneIntervaloCerrado(int $socioId): bool
    {
        return DB::table('socio_afiliacion_vigencias')
            ->where('socio_id', $socioId)
            ->whereNotNull('hasta_exclusivo')
            ->exists();
    }

    private function ultimoCeseDesdeIntervalos(int $socioId): ?Carbon
    {
        $max = DB::table('socio_afiliacion_vigencias')
            ->where('socio_id', $socioId)
            ->whereNotNull('hasta_exclusivo')
            ->max('hasta_exclusivo');

        return $max ? Carbon::parse($max)->startOfDay() : null;
    }

    private function materializarHistoriaSiFalta(Socio $socio, Carbon $efectiva): void
    {
        $existentes = DB::table('socio_afiliacion_vigencias')->where('socio_id', $socio->id)->count();
        if ($existentes > 0) {
            return;
        }

        $desde = Carbon::parse($socio->fecha_ingreso->toDateString())->startOfDay();
        $hasta = $socio->fecha_cese
            ? Carbon::parse($socio->fecha_cese->toDateString())->startOfDay()
            : $efectiva;

        if ($hasta->lte($desde)) {
            $hasta = $efectiva;
        }

        $this->intervalos->registrarIntervalo(
            $socio,
            $desde->toDateString(),
            $hasta->toDateString(),
            'M02_HISTORIA_BACKFILL',
            1,
            null,
        );
    }

    /**
     * @return array{0: Carbon, 1: string}
     */
    private function calcularHabilitacion(Socio $socio, Carbon $efectiva, ?Carbon $ceseAnterior): array
    {
        $modo = (string) Config::get('bienestar.m02.reingreso_carencia_modo', 'reinicio_completo');
        $gapMax = (int) Config::get('bienestar.m02.reingreso_gap_max_dias_continuidad', 365);

        if ($modo === 'continuidad_acreditada' && $ceseAnterior !== null) {
            $gap = $ceseAnterior->diffInDays($efectiva, false);
            if ($gap >= 0 && $gap <= $gapMax && $socio->fecha_habilitacion_beneficios !== null) {
                $habPrev = Carbon::parse($socio->fecha_habilitacion_beneficios->toDateString())->startOfDay();
                if ($habPrev->gt($efectiva)) {
                    return [$habPrev, 'continuidad_acreditada'];
                }
            }
        }

        return [
            ReglasReembolso::fechaHabilitacionBeneficios($efectiva),
            'reinicio_completo',
        ];
    }
}