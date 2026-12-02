<?php

namespace App\Services\M08;

use App\Exceptions\M11ConflictoException;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class M08ConfirmarAporteMunicipalService
{
    public const RECURSO_TIPO = 'm08_aporte_municipal';

    private const ACCION_CONFIRMAR = 'M08_CONFIRMAR_APORTE';

    public function __construct(
        private readonly M08AccesoM11 $acceso,
        private readonly M08AuditoriaRegistro $auditoria,
        private readonly M08GuardarAporteMunicipalService $serializador,
    ) {}

    /**
     * @param  array{evidencia_acta_id: int, version?: int}  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function confirmar(User $actor, int $aporteId, array $payload, string $idempotencyKey): array
    {
        $this->acceso->puedeConfirmarCalculo($actor);
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $previo = M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION_CONFIRMAR)
            ->where('recurso_tipo', self::RECURSO_TIPO)
            ->where('recurso_id', $aporteId)
            ->where('clave', $clave)
            ->first();
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $evidenciaActa = (int) $payload['evidencia_acta_id'];
        if (! DB::table('m11_evidencias_acto')->where('id', $evidenciaActa)->exists()) {
            throw new HttpException(422, 'Evidencia M11 no válida.');
        }

        $versionEsperada = isset($payload['version']) ? (int) $payload['version'] : null;
        $operacionId = (string) Str::uuid();
        $movsAntes = (int) DB::table('movimientos_financieros')->count();

        return DB::transaction(function () use (
            $actor,
            $aporteId,
            $evidenciaActa,
            $versionEsperada,
            $clave,
            $operacionId,
            $movsAntes,
        ) {
            $aporte = DB::table('aportes_municipales')->where('id', $aporteId)->lockForUpdate()->first();
            if ($aporte === null) {
                throw new HttpException(404, 'Aporte municipal no encontrado.');
            }
            if ($aporte->estado === 'CONFIRMADO') {
                throw new M11ConflictoException('APORTE_YA_CONFIRMADO', 'El cálculo ya fue confirmado.');
            }
            if ($versionEsperada !== null && (int) $aporte->version !== $versionEsperada) {
                throw new M11ConflictoException('VERSION_OBSOLETA', 'La versión del cálculo cambió.');
            }

            $otro = DB::table('aportes_municipales')
                ->where('anio_presupuestario', $aporte->anio_presupuestario)
                ->where('estado', 'CONFIRMADO')
                ->where('id', '<>', $aporteId)
                ->exists();
            if ($otro) {
                throw new M11ConflictoException('APORTE_YA_CONFIRMADO', 'Ya existe un cálculo confirmado para el año.');
            }

            DB::table('aportes_municipales')->where('id', $aporteId)->update([
                'estado' => 'CONFIRMADO',
                'confirmado_por' => $actor->id,
                'confirmado_at' => now('UTC'),
                'evidencia_acta_id' => $evidenciaActa,
                'version' => ((int) $aporte->version) + 1,
                'updated_at' => now('UTC'),
            ]);

            if (DB::table('movimientos_financieros')->count() !== $movsAntes) {
                throw new HttpException(500, 'La confirmación no debe alterar la caja.');
            }

            $fresh = DB::table('aportes_municipales')->where('id', $aporteId)->first();
            $body = ['data' => $this->serializador->serializar($fresh, 0)];
            M11MutacionIdempotencia::query()->create([
                'actor_id' => $actor->id,
                'accion' => self::ACCION_CONFIRMAR,
                'recurso_tipo' => self::RECURSO_TIPO,
                'recurso_id' => $aporteId,
                'clave' => $clave,
                'http_status' => 200,
                'resultado' => $body,
            ]);

            $this->auditoria->aporteConfirmado($actor->id, $aporteId, [
                'anio_presupuestario' => (int) $fresh->anio_presupuestario,
                'monto_calculado' => $fresh->monto_calculado_clp,
                'version' => (int) $fresh->version,
            ], $operacionId);

            return ['status' => 200, 'body' => $body];
        });
    }
}