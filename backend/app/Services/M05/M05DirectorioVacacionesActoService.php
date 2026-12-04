<?php

namespace App\Services\M05;

use App\Exceptions\M11ConflictoException;
use App\Models\M11MutacionIdempotencia;
use App\Models\Socio;
use App\Models\User;
use App\Services\M14\M14CalculoPorcentajeService;
use App\Services\M14\M14ResolucionVersionService;
use App\Support\BeneficioClaveOtorgamiento;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M05DirectorioVacacionesActoService
{
    public const RECURSO_TIPO = 'm05_vacaciones_acto';

    private const ACCION_CONFIRMAR = 'M05_CONFIRMAR_VACACIONES';

    public function __construct(
        private readonly M05BeneficiosAccesoM11 $acceso,
        private readonly VacacionesDecretoEvidenciaService $decretos,
        private readonly M05BeneficiosAuditoriaRegistro $auditoria,
        private readonly M14ResolucionVersionService $resolucion,
        private readonly M14CalculoPorcentajeService $calculo,
    ) {}

    /**
     * @param  array{
     *   socio_id: int,
     *   periodo_clave: string,
     *   decreto_ref: string,
     *   respaldo_documento_id: int,
     *   fecha_referencia_regla: string,
     *   evidencia_acta_id: int
     * }  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function confirmar(User $actor, array $payload, string $idempotencyKey): array
    {
        $this->acceso->puedeResolverDirectorio($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION_CONFIRMAR)
            ->where('recurso_tipo', self::RECURSO_TIPO)
            ->where('recurso_id', (int) $payload['socio_id'])
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        if (! app()->environment(['local', 'testing'])) {
            throw new HttpException(503, 'Acto Vacaciones solo en local/testing.');
        }

        $socio = Socio::query()->with('user')->findOrFail((int) $payload['socio_id']);
        $periodoClave = trim((string) $payload['periodo_clave']);
        $decretoRef = trim((string) $payload['decreto_ref']);
        $respaldoId = (int) $payload['respaldo_documento_id'];
        $fechaRef = trim((string) $payload['fecha_referencia_regla']);

        $errores = $this->decretos->validarContraFila((int) $socio->id, $periodoClave, $decretoRef, $respaldoId);
        if ($errores !== []) {
            throw new HttpException(422, implode(' ', $errores));
        }

        $evidencia = $this->decretos->leer($respaldoId);
        if ($evidencia['dias_habiles_continuos'] < BeneficioClaveOtorgamiento::MIN_DIAS_HABILES_VACACIONES) {
            throw new HttpException(422, 'Los días hábiles acreditados son insuficientes (mínimo 10).');
        }

        $calc = $this->resolverCalculoVacaciones($fechaRef);
        if (isset($calc['code'])) {
            throw new M11ConflictoException($calc['code'], 'No hay regla vigente para Vacaciones.');
        }

        $claveOtorgamiento = BeneficioClaveOtorgamiento::generarVacaciones(
            (int) $socio->id,
            $periodoClave,
            $evidencia['unidad_acreditada'],
        );

        $movsAntes = DB::table('movimientos_financieros')->count();

        try {
            $resultado = DB::transaction(function () use (
                $actor,
                $socio,
                $periodoClave,
                $decretoRef,
                $evidencia,
                $claveOtorgamiento,
                $calc,
                $payload,
                $movsAntes,
            ) {
                if (DB::table('beneficio_otorgamientos')->where('clave_canonica', $claveOtorgamiento)->exists()) {
                    throw new M11ConflictoException('OTORGAMIENTO_DUPLICADO', 'Ya existe otorgamiento para este beneficio y unidad.');
                }

                $otorgId = DB::table('beneficio_otorgamientos')->insertGetId([
                    'clave_canonica' => $claveOtorgamiento,
                    'beneficio_codigo' => BeneficioClaveOtorgamiento::BENEFICIO_VACACIONES,
                    'socio_id' => $socio->id,
                    'periodo_clave' => $periodoClave,
                    'unidad_acreditada' => $evidencia['unidad_acreditada'],
                    'decreto_ref' => $decretoRef,
                    'liquidacion_partida_id' => null,
                    'solicitud_id' => null,
                    'estado' => 'CONFIRMADO',
                    'confirmado_at' => now(),
                ]);

                if (DB::table('movimientos_financieros')->count() !== $movsAntes) {
                    throw new \RuntimeException('La confirmación no debe alterar caja.');
                }

                $operacionId = hash('sha256', 'M05|VACACIONES|'.$otorgId);
                $this->auditoria->resolucion('VACACIONES_ACTO_CONFIRMADO', $actor->id, (int) $socio->id, [
                    'otorgamiento_id' => $otorgId,
                    'clave_canonica' => $claveOtorgamiento,
                    'importe_clp' => (int) $calc['calculo']['importe_redondeado_clp'],
                    'regla_version_id' => $calc['regla_version_id'],
                    'evidencia_acta_id' => (int) $payload['evidencia_acta_id'],
                    'dias_habiles' => $evidencia['dias_habiles_continuos'],
                ], $operacionId);

                return [
                    'otorgamiento_id' => $otorgId,
                    'clave_canonica' => $claveOtorgamiento,
                    'socio_id' => (int) $socio->id,
                    'importe_clp' => (int) $calc['calculo']['importe_redondeado_clp'],
                    'regla_version_id' => $calc['regla_version_id'],
                    'base_version_id' => $calc['base_version_id'],
                    'dias_habiles_continuos' => $evidencia['dias_habiles_continuos'],
                ];
            });
        } catch (M11ConflictoException $e) {
            throw $e;
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_contains($e->getMessage(), 'beneficio_otorgamientos.clave_canonica')) {
                throw new M11ConflictoException('OTORGAMIENTO_DUPLICADO', 'Ya existe otorgamiento para este beneficio y unidad.');
            }
            throw $e;
        }

        $body = ['data' => $resultado];
        M11MutacionIdempotencia::query()->create([
            'clave' => $clave,
            'actor_id' => $actor->id,
            'accion' => self::ACCION_CONFIRMAR,
            'recurso_tipo' => self::RECURSO_TIPO,
            'recurso_id' => (int) $socio->id,
            'http_status' => 201,
            'resultado' => $body,
        ]);

        return ['status' => 201, 'body' => $body];
    }

    /**
     * @return array{regla_version_id: int, base_version_id: int, calculo: array<string, mixed>, code?: string}
     */
    private function resolverCalculoVacaciones(string $fechaRef): array
    {
        $regla = DB::table('reglas_configuracion')
            ->where('codigo', BeneficioClaveOtorgamiento::BENEFICIO_VACACIONES)
            ->where('clase', 'BENEFICIO')
            ->first();
        if (! $regla) {
            return ['regla_version_id' => 0, 'base_version_id' => 0, 'calculo' => [], 'code' => 'BASE_NO_VIGENTE'];
        }

        $agenda = $this->resolucion->resolverEstadoAgenda((int) $regla->id, $fechaRef);
        if ($agenda['estado_efectivo'] !== 'VIGENTE' || $agenda['version_id'] === null) {
            return ['regla_version_id' => 0, 'base_version_id' => 0, 'calculo' => [], 'code' => 'BASE_NO_VIGENTE'];
        }

        $version = DB::table('configuracion_versiones')->where('id', $agenda['version_id'])->first();
        $datos = json_decode($version->datos, true, 512, JSON_THROW_ON_ERROR);
        $calculoDatos = $datos['calculo'] ?? $datos;
        $calculo = $this->calculo->calcular(
            $this->resolucion,
            (string) $calculoDatos['base_codigo'],
            (string) $calculoDatos['tasa_pct'],
            $fechaRef,
            (string) ($calculoDatos['redondeo_codigo'] ?? 'HALF_UP'),
        );
        if (isset($calculo['code'])) {
            return ['regla_version_id' => (int) $version->id, 'base_version_id' => 0, 'calculo' => $calculo, 'code' => $calculo['code']];
        }

        return [
            'regla_version_id' => (int) $version->id,
            'base_version_id' => (int) $calculo['base_version_id'],
            'calculo' => $calculo,
        ];
    }
}