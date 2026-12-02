<?php

namespace App\Services\M08;

use App\Exceptions\AporteConflictoException;
use App\Exceptions\M11ConflictoException;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M08TransferenciaAporteMunicipalService
{
    public const RECURSO_TIPO = 'm08_aporte_municipal';

    private const ACCION_TRANSFERENCIA = 'M08_REGISTRAR_TRANSFERENCIA';

    public function __construct(
        private readonly M08AccesoM11 $acceso,
        private readonly M08IngresoMunicipalFinanzasService $finanzas,
        private readonly M08AuditoriaRegistro $auditoria,
        private readonly M08GuardarAporteMunicipalService $serializador,
    ) {}

    /**
     * @param  array{
     *   cuenta_id: int,
     *   medio: string,
     *   fecha_efectiva: string,
     *   monto_clp: int,
     *   referencia: string,
     *   documento_id: int
     * }  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function registrar(User $actor, int $aporteId, array $payload, string $idempotencyKey): array
    {
        $this->acceso->puedeRegistrarRecepcion($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION_TRANSFERENCIA)
            ->where('recurso_tipo', self::RECURSO_TIPO)
            ->where('recurso_id', $aporteId)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $monto = (int) $payload['monto_clp'];
        if ($monto < 1) {
            throw new HttpException(422, 'monto_clp inválido.');
        }

        $operacionId = (string) Str::uuid();

        try {
            return DB::transaction(function () use ($actor, $aporteId, $payload, $clave, $monto, $operacionId) {
                $duplicado = M11MutacionIdempotencia::query()
                    ->where('actor_id', $actor->id)
                    ->where('accion', self::ACCION_TRANSFERENCIA)
                    ->where('recurso_tipo', self::RECURSO_TIPO)
                    ->where('recurso_id', $aporteId)
                    ->where('clave', $clave)
                    ->lockForUpdate()
                    ->first();
                if ($duplicado) {
                    return ['status' => (int) $duplicado->http_status, 'body' => $duplicado->resultado];
                }

                $aporte = DB::table('aportes_municipales')->where('id', $aporteId)->lockForUpdate()->first();
                if ($aporte === null) {
                    throw new HttpException(404, 'Aporte municipal no encontrado.');
                }
                if ($aporte->estado !== 'CONFIRMADO') {
                    throw new M11ConflictoException('APORTE_NO_CONFIRMADO', 'Solo aportes confirmados admiten transferencias.');
                }

                $montoCalculado = (int) bcmul((string) $aporte->monto_calculado_clp, '1', 0);
                $montoPrevio = (int) DB::table('aporte_municipal_transferencias')
                    ->where('aporte_municipal_id', $aporteId)
                    ->sum('monto_clp');
                if ($montoPrevio + $monto > $montoCalculado && ! config('bienestar.m08.politica_sintetica_excedente', true)) {
                    throw new HttpException(422, 'El monto excede el cálculo anual (PV-M08 pendiente).');
                }

                $ingreso = $this->finanzas->acreditar(
                    $actor,
                    (int) $payload['cuenta_id'],
                    (string) $payload['medio'],
                    (string) $payload['fecha_efectiva'],
                    $monto,
                    (string) $payload['referencia'],
                    (int) $payload['documento_id'],
                );

                $transferenciaId = (int) DB::table('aporte_municipal_transferencias')->insertGetId([
                    'aporte_municipal_id' => $aporteId,
                    'fecha_transferencia' => $payload['fecha_efectiva'],
                    'monto_clp' => $monto,
                    'referencia' => $payload['referencia'],
                    'referencia_normalizada' => $ingreso['referencia_normalizada'],
                    'cuenta_id' => (int) $payload['cuenta_id'],
                    'medio' => $payload['medio'],
                    'movimiento_financiero_id' => $ingreso['movimiento']->id,
                    'documento_id' => (int) $payload['documento_id'],
                    'registrado_por' => $actor->id,
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);

                $totalRecibido = $montoPrevio + $monto;
                $body = [
                    'data' => [
                        'transferencia_id' => $transferenciaId,
                        'aporte_id' => $aporteId,
                        'movimiento_financiero_id' => $ingreso['movimiento']->id,
                        'monto_clp' => $monto,
                        'total_recibido_clp' => $totalRecibido,
                        'monto_calculado_clp' => $montoCalculado,
                        'diferencia_clp' => $montoCalculado - $totalRecibido,
                        'referencia' => $payload['referencia'],
                    ],
                ];

                M11MutacionIdempotencia::query()->create([
                    'actor_id' => $actor->id,
                    'accion' => self::ACCION_TRANSFERENCIA,
                    'recurso_tipo' => self::RECURSO_TIPO,
                    'recurso_id' => $aporteId,
                    'clave' => $clave,
                    'http_status' => 201,
                    'resultado' => $body,
                ]);

                $this->auditoria->transferenciaRegistrada($actor->id, $transferenciaId, [
                    'aporte_id' => $aporteId,
                    'monto_clp' => $monto,
                    'movimiento_financiero_id' => $ingreso['movimiento']->id,
                ], $operacionId);

                return ['status' => 201, 'body' => $body];
            });
        } catch (AporteConflictoException $e) {
            throw new M11ConflictoException($e->codigo, $e->getMessage());
        }
    }

    public function puedeDescargarRespaldo(User $actor, int $documentoId): void
    {
        $this->acceso->puedeConsultar($actor);
        $vinculo = DB::table('aporte_municipal_transferencias')->where('documento_id', $documentoId)->exists();
        if (! $vinculo) {
            throw new HttpException(404, 'Respaldo no encontrado.');
        }
    }
}