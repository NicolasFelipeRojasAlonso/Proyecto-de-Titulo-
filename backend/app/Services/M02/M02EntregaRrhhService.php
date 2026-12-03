<?php

namespace App\Services\M02;

use App\Exceptions\M11ConflictoException;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Entrega simulada de alta a RR.HH. (M02 SOC-07 · canal local · FV-05/PV-12 productivo pendiente).
 */
final class M02EntregaRrhhService
{
    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function enviar(
        User $actor,
        Socio $socio,
        ?int $intervaloVigenciaId,
        ?int $vigenciaVersion,
        string $idempotencyKey,
    ): array {
        if (! Config::get('bienestar.m02.pv_entrega_rrhh_sintetica', true)) {
            throw new HttpException(503, 'Entrega RR.HH. M02 pendiente de canal productivo (FV-05/PV-12).');
        }

        $claveIdem = trim($idempotencyKey);
        if ($claveIdem === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $intervalo = $this->resolverIntervalo($socio, $intervaloVigenciaId, $vigenciaVersion);

        $claveCanonica = $this->claveCanonica(
            (int) $socio->id,
            (string) $intervalo->desde,
            (int) ($intervalo->version ?? 1),
        );

        $existente = DB::table('m02_entrega_rrhh')->where('clave_canonica', $claveCanonica)->first();
        if ($existente !== null) {
            return $this->respuestaEntrega($existente, true);
        }

        $porIdem = DB::table('m02_entrega_rrhh')->where('idempotency_envio', $claveIdem)->first();
        if ($porIdem !== null) {
            return $this->respuestaEntrega($porIdem, true);
        }

        return DB::transaction(function () use ($actor, $socio, $intervalo, $claveCanonica, $claveIdem) {
            $id = (int) DB::table('m02_entrega_rrhh')->insertGetId([
                'socio_id' => $socio->id,
                'intervalo_vigencia_id' => (int) $intervalo->id,
                'clave_canonica' => $claveCanonica,
                'vigencia_version' => (int) ($intervalo->version ?? 1),
                'fecha_alta_efectiva' => $intervalo->desde,
                'estado' => 'ENVIADO',
                'canal' => 'M02_RRHH_SYNTH',
                'idempotency_envio' => $claveIdem,
                'enviado_at' => now(),
                'actor_envio_id' => $actor->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $row = DB::table('m02_entrega_rrhh')->where('id', $id)->first();

            return [
                'status' => 201,
                'body' => [
                    'data' => $this->mapEntrega($row),
                    'meta' => [
                        'idempotente' => false,
                        'fv05_canal_pendiente' => Config::get('bienestar.m02.fv05_canal_rrhh_pendiente', true),
                        'pv12_formato_pendiente' => Config::get('bienestar.m02.pv12_formato_rrhh_pendiente', true),
                    ],
                ],
            ];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function confirmarAcuse(
        User $actor,
        Socio $socio,
        int $entregaId,
        string $acuseRef,
        string $idempotencyKey,
    ): array {
        if (! Config::get('bienestar.m02.pv_entrega_rrhh_sintetica', true)) {
            throw new HttpException(503, 'Acuse RR.HH. M02 pendiente de canal productivo.');
        }

        $acuseRef = trim($acuseRef);
        if (strlen($acuseRef) < 4) {
            throw new HttpException(422, 'acuse_ref inválido.');
        }

        $claveIdem = trim($idempotencyKey);

        return DB::transaction(function () use ($actor, $socio, $entregaId, $acuseRef, $claveIdem) {
            $row = DB::table('m02_entrega_rrhh')
                ->where('id', $entregaId)
                ->where('socio_id', $socio->id)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                throw new HttpException(404, 'Entrega RR.HH. no encontrada.');
            }

            if ($row->estado === 'CONFIRMADO') {
                return [
                    'status' => 200,
                    'body' => [
                        'data' => $this->mapEntrega($row),
                        'meta' => ['idempotente' => true],
                    ],
                ];
            }

            if ($row->estado !== 'ENVIADO') {
                throw new M11ConflictoException(
                    'ESTADO_ENTREGA_INVALIDO',
                    'La entrega no está en estado ENVIADO.',
                );
            }

            DB::table('m02_entrega_rrhh')->where('id', $entregaId)->update([
                'estado' => 'CONFIRMADO',
                'acuse_at' => now(),
                'acuse_ref' => substr($acuseRef, 0, 128),
                'actor_acuse_id' => $actor->id,
                'updated_at' => now(),
            ]);

            unset($claveIdem);

            $actualizado = DB::table('m02_entrega_rrhh')->where('id', $entregaId)->first();

            return [
                'status' => 200,
                'body' => [
                    'data' => $this->mapEntrega($actualizado),
                    'meta' => [
                        'idempotente' => false,
                        'sin_movimiento_caja' => true,
                    ],
                ],
            ];
        });
    }

    private function claveCanonica(int $socioId, string $desde, int $version): string
    {
        return sprintf('M02|socio:%d|desde:%s|v:%d', $socioId, $desde, $version);
    }

    private function resolverIntervalo(Socio $socio, ?int $intervaloId, ?int $version): object
    {
        if ($intervaloId !== null) {
            $row = DB::table('socio_afiliacion_vigencias')
                ->where('id', $intervaloId)
                ->where('socio_id', $socio->id)
                ->first();
            if ($row === null) {
                throw new HttpException(422, 'intervalo_vigencia_id no pertenece al socio.');
            }

            return $row;
        }

        $query = DB::table('socio_afiliacion_vigencias')
            ->where('socio_id', $socio->id)
            ->orderByDesc('desde');

        if ($version !== null) {
            $query->where('version', $version);
        }

        $row = $query->first();
        if ($row === null) {
            throw new HttpException(422, 'No hay intervalo de vigencia para entregar a RR.HH.');
        }

        return $row;
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function respuestaEntrega(object $row, bool $idempotente): array
    {
        return [
            'status' => $idempotente ? 200 : 201,
            'body' => [
                'data' => $this->mapEntrega($row),
                'meta' => ['idempotente' => $idempotente],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapEntrega(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'socio_id' => (int) $row->socio_id,
            'intervalo_vigencia_id' => $row->intervalo_vigencia_id ? (int) $row->intervalo_vigencia_id : null,
            'clave_canonica' => $row->clave_canonica,
            'vigencia_version' => (int) $row->vigencia_version,
            'fecha_alta_efectiva' => $row->fecha_alta_efectiva,
            'estado' => $row->estado,
            'canal' => $row->canal,
            'enviado_at' => $row->enviado_at,
            'acuse_at' => $row->acuse_at,
            'acuse_ref' => $row->acuse_ref,
        ];
    }
}