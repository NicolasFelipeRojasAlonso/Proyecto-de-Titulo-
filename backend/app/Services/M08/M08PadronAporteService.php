<?php

namespace App\Services\M08;

use App\Exceptions\M11ConflictoException;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use App\Support\M08AporteMunicipalOperativo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M08PadronAporteService
{
    public const RECURSO_TIPO = 'm08_padron_aporte';

    private const ACCION_CONFIRMAR = 'M08_CONFIRMAR_PADRON';

    public function __construct(
        private readonly M08AccesoM11 $acceso,
        private readonly M02VigenciaHistoricaService $vigencia,
        private readonly M08AuditoriaRegistro $auditoria,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function consultarPorAnio(User $actor, int $anio): array
    {
        $this->acceso->puedeConsultar($actor);
        $padron = DB::table('padrones_aporte')->where('anio_presupuestario', $anio)->first();
        if ($padron === null) {
            return [
                'status' => 200,
                'body' => [
                    'data' => null,
                    'meta' => [
                        'anio_presupuestario' => $anio,
                        'fecha_corte_esperada' => M08AporteMunicipalOperativo::fechaCorteParaAnio($anio),
                    ],
                ],
            ];
        }

        return ['status' => 200, 'body' => ['data' => $this->serializarPadron($padron, true)]];
    }

    /**
     * @param  array{
     *   anio_presupuestario: int,
     *   fuente_documento_id?: int|null,
     *   fuente_ref?: string|null
     * }  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function generarBorrador(User $actor, array $payload): array
    {
        $this->acceso->puedeGenerarPadron($actor);
        $anio = (int) $payload['anio_presupuestario'];
        if ($anio < 2000 || $anio > 2100) {
            throw new HttpException(422, 'Año presupuestario inválido.');
        }

        $existente = DB::table('padrones_aporte')->where('anio_presupuestario', $anio)->first();
        if ($existente !== null && $existente->estado === 'CONGELADO') {
            throw new M11ConflictoException('PADRON_CONGELADO', 'El padrón del año ya está congelado.');
        }

        $corte = Carbon::parse(M08AporteMunicipalOperativo::fechaCorteParaAnio($anio))->startOfDay();
        $incluidos = $this->vigencia->sociosIncluidosAlCorte($corte);
        $evidenciaCompleta = $this->vigencia->evidenciaM02Completa($incluidos);
        $cantidad = count($incluidos);
        $operacionId = (string) Str::uuid();

        return DB::transaction(function () use (
            $actor,
            $anio,
            $corte,
            $incluidos,
            $evidenciaCompleta,
            $cantidad,
            $existente,
            $payload,
            $operacionId,
        ) {
            $version = $existente ? ((int) $existente->version + 1) : 1;
            $fuenteDoc = isset($payload['fuente_documento_id']) ? (int) $payload['fuente_documento_id'] : null;
            $fuenteRef = isset($payload['fuente_ref']) ? trim((string) $payload['fuente_ref']) : 'M02_VIGENCIA_HISTORICA_SYNTH';

            if ($existente !== null) {
                DB::table('padron_aporte_socios')->where('padron_id', $existente->id)->delete();
                DB::table('padrones_aporte')->where('id', $existente->id)->update([
                    'fecha_corte' => $corte->toDateString(),
                    'estado' => 'BORRADOR',
                    'version' => $version,
                    'fuente_tipo' => $evidenciaCompleta ? 'M02_CERTIFICADO' : 'M02_INCOMPLETO',
                    'fuente_ref' => $fuenteRef,
                    'fuente_documento_id' => $fuenteDoc,
                    'cantidad_socios' => $cantidad,
                    'requiere_fuente_demostracion' => ! $evidenciaCompleta,
                    'evidencia_m02_completa' => $evidenciaCompleta,
                    'creado_por' => $actor->id,
                    'confirmado_at' => null,
                    'confirmado_por' => null,
                    'fuente_certificada_demostracion_id' => null,
                    'updated_at' => now('UTC'),
                ]);
                $padronId = (int) $existente->id;
            } else {
                $padronId = (int) DB::table('padrones_aporte')->insertGetId([
                    'anio_presupuestario' => $anio,
                    'fecha_corte' => $corte->toDateString(),
                    'estado' => 'BORRADOR',
                    'version' => $version,
                    'fuente_tipo' => $evidenciaCompleta ? 'M02_CERTIFICADO' : 'M02_INCOMPLETO',
                    'fuente_ref' => $fuenteRef,
                    'fuente_documento_id' => $fuenteDoc,
                    'cantidad_socios' => $cantidad,
                    'requiere_fuente_demostracion' => ! $evidenciaCompleta,
                    'evidencia_m02_completa' => $evidenciaCompleta,
                    'es_sintetico' => true,
                    'creado_por' => $actor->id,
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            }

            $filas = [];
            $vistos = [];
            foreach ($incluidos as $fila) {
                $socioId = (int) $fila['socio']->id;
                if (isset($vistos[$socioId])) {
                    continue;
                }
                $vistos[$socioId] = true;
                $filas[] = [
                    'padron_id' => $padronId,
                    'socio_id' => $socioId,
                    'identificacion_historica' => $fila['identificacion_historica'],
                    'fecha_ingreso_ref' => $fila['fecha_ingreso_ref'],
                    'fecha_cese_ref' => $fila['fecha_cese_ref'],
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ];
            }
            if ($filas !== []) {
                DB::table('padron_aporte_socios')->insert($filas);
            }

            $padron = DB::table('padrones_aporte')->where('id', $padronId)->first();
            $this->auditoria->padronGenerado($actor->id, $padronId, [
                'anio_presupuestario' => $anio,
                'fecha_corte' => $corte->toDateString(),
                'cantidad_socios' => $cantidad,
                'version' => $version,
                'requiere_fuente_demostracion' => ! $evidenciaCompleta,
            ], $operacionId);

            return ['status' => 201, 'body' => ['data' => $this->serializarPadron($padron, true)]];
        });
    }

    /**
     * @param  array{fuente_certificada_demostracion_id?: int|null, evidencia_acta_id: int}  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function confirmar(User $actor, int $padronId, array $payload, string $idempotencyKey): array
    {
        $this->acceso->puedeConfirmarPadron($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION_CONFIRMAR)
            ->where('recurso_tipo', self::RECURSO_TIPO)
            ->where('recurso_id', $padronId)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $padron = DB::table('padrones_aporte')->where('id', $padronId)->first();
        if ($padron === null) {
            throw new HttpException(404, 'Padrón no encontrado.');
        }
        if ($padron->estado === 'CONGELADO') {
            throw new M11ConflictoException('PADRON_YA_CONGELADO', 'El padrón ya fue confirmado.');
        }
        if ((int) $padron->cantidad_socios < 1) {
            throw new HttpException(422, 'No existe padrón histórico con socios para confirmar.');
        }

        $demostracionId = isset($payload['fuente_certificada_demostracion_id'])
            ? (int) $payload['fuente_certificada_demostracion_id']
            : null;
        if ($padron->requiere_fuente_demostracion) {
            $esperada = (int) config('bienestar.m08.fuente_demostracion_evidencia_id', 8100);
            if ($demostracionId === null || $demostracionId !== $esperada) {
                throw new HttpException(422, 'Se requiere fuente certificada de demostración autorizada para confirmar el padrón.');
            }
            if (! DB::table('m11_evidencias_acto')->where('id', $demostracionId)->exists()) {
                throw new HttpException(422, 'La fuente certificada de demostración no está registrada.');
            }
        }

        $evidenciaActa = (int) $payload['evidencia_acta_id'];
        if (! DB::table('m11_evidencias_acto')->where('id', $evidenciaActa)->exists()) {
            throw new HttpException(422, 'Evidencia M11 de autorización no válida.');
        }

        $operacionId = (string) Str::uuid();

        return DB::transaction(function () use ($actor, $padron, $padronId, $demostracionId, $evidenciaActa, $operacionId, $clave) {
            $actualizado = DB::table('padrones_aporte')
                ->where('id', $padronId)
                ->where('estado', 'BORRADOR')
                ->update([
                    'estado' => 'CONGELADO',
                    'fuente_certificada_demostracion_id' => $demostracionId,
                    'confirmado_por' => $actor->id,
                    'confirmado_at' => now('UTC'),
                    'version' => ((int) $padron->version) + 1,
                    'updated_at' => now('UTC'),
                ]);
            if ($actualizado !== 1) {
                throw new M11ConflictoException('PADRON_YA_CONGELADO', 'El padrón ya fue confirmado.');
            }

            $padronFresh = DB::table('padrones_aporte')->where('id', $padronId)->first();
            $body = ['data' => $this->serializarPadron($padronFresh, true)];

            M11MutacionIdempotencia::query()->create([
                'actor_id' => $actor->id,
                'accion' => self::ACCION_CONFIRMAR,
                'recurso_tipo' => self::RECURSO_TIPO,
                'recurso_id' => $padronId,
                'clave' => $clave,
                'http_status' => 200,
                'resultado' => $body,
            ]);

            $this->auditoria->padronConfirmado($actor->id, $padronId, [
                'anio_presupuestario' => (int) $padronFresh->anio_presupuestario,
                'fecha_corte' => $padronFresh->fecha_corte,
                'cantidad_socios' => (int) $padronFresh->cantidad_socios,
                'version' => (int) $padronFresh->version,
                'evidencia_acta_id' => $evidenciaActa,
            ], $operacionId);

            return ['status' => 200, 'body' => $body];
        });
    }

    /**
     * @param  object  $padron
     * @return array<string, mixed>
     */
    private function serializarPadron(object $padron, bool $incluirMiembros): array
    {
        $data = [
            'id' => (int) $padron->id,
            'anio_presupuestario' => (int) $padron->anio_presupuestario,
            'fecha_corte' => $padron->fecha_corte,
            'estado' => $padron->estado,
            'version' => (int) $padron->version,
            'fuente_tipo' => $padron->fuente_tipo,
            'fuente_ref' => $padron->fuente_ref,
            'fuente_documento_id' => $padron->fuente_documento_id !== null ? (int) $padron->fuente_documento_id : null,
            'fuente_certificada_demostracion_id' => $padron->fuente_certificada_demostracion_id !== null
                ? (int) $padron->fuente_certificada_demostracion_id
                : null,
            'cantidad_socios' => (int) $padron->cantidad_socios,
            'requiere_fuente_demostracion' => (bool) $padron->requiere_fuente_demostracion,
            'evidencia_m02_completa' => (bool) $padron->evidencia_m02_completa,
            'es_sintetico' => (bool) $padron->es_sintetico,
            'confirmado_at' => $padron->confirmado_at,
            'formula_referencia' => 'N socios × 4 UTM × valor UTM (sintético en testing)',
        ];

        if ($incluirMiembros) {
            $data['miembros'] = DB::table('padron_aporte_socios')
                ->where('padron_id', $padron->id)
                ->orderBy('socio_id')
                ->get(['socio_id', 'identificacion_historica', 'fecha_ingreso_ref', 'fecha_cese_ref'])
                ->map(fn ($m) => [
                    'socio_id' => (int) $m->socio_id,
                    'identificacion_historica' => $m->identificacion_historica,
                    'fecha_ingreso_ref' => $m->fecha_ingreso_ref,
                    'fecha_cese_ref' => $m->fecha_cese_ref,
                ])->all();
        }

        return $data;
    }
}