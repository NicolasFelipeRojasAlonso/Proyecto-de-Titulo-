<?php

namespace App\Services\Aportes;

use App\Enums\EstadoImportacionDescuento;
use App\Services\M07\M07EventoAuditoriaRegistro;
use App\Services\M07\M07OperacionBitacora;
use App\Models\AporteIdempotencia;
use App\Models\ImportacionDescuento;
use App\Models\User;
use App\Exceptions\AporteConflictoException;
use Illuminate\Support\Facades\DB;

class DescartarImportacionNominaService
{
    public const ACCION = 'IMPORTACION_DESCARTAR';

    /**
     * @return array{status: int, data: array<string, mixed>}
     */
    public function ejecutar(ImportacionDescuento $importacion, User $actor, string $motivo, string $idempotencyKey): array
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \DomainException('El motivo de descarte es obligatorio.');
        }

        $clave = trim($idempotencyKey);
        if ($clave === '' || strlen($clave) > 128) {
            throw new \DomainException('Idempotency-Key inválida.');
        }

        $existente = AporteIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', self::ACCION)
            ->where('recurso_tipo', 'importacion_descuento')
            ->where('recurso_id', $importacion->id)
            ->where('clave', $clave)
            ->first();
        if ($existente) {
            return [
                'status' => $existente->http_status,
                'data' => $existente->resultado,
            ];
        }

        if ($importacion->estado === EstadoImportacionDescuento::Descartada) {
            return [
                'status' => 200,
                'data' => $this->payload($importacion->fresh(['periodoAporte'])),
            ];
        }

        return DB::transaction(function () use ($importacion, $actor, $motivo, $clave) {
            /** @var ImportacionDescuento $importacion */
            $importacion = ImportacionDescuento::query()
                ->whereKey($importacion->id)
                ->lockForUpdate()
                ->firstOrFail();

            $duplicado = AporteIdempotencia::query()
                ->where('actor_id', $actor->id)
                ->where('accion', self::ACCION)
                ->where('recurso_tipo', 'importacion_descuento')
                ->where('recurso_id', $importacion->id)
                ->where('clave', $clave)
                ->first();
            if ($duplicado) {
                return [
                    'status' => $duplicado->http_status,
                    'data' => $duplicado->resultado,
                ];
            }

            if (! in_array($importacion->estado, [EstadoImportacionDescuento::Cargada, EstadoImportacionDescuento::Validada], true)) {
                throw new AporteConflictoException(
                    'ESTADO_INVALIDO',
                    'Solo se pueden descartar lotes en estado CARGADA o VALIDADA.',
                );
            }

            $importacion->estado = EstadoImportacionDescuento::Descartada;
            $importacion->motivo_descarte = $motivo;
            $importacion->descartado_por = $actor->id;
            $importacion->descartado_at = now();
            $importacion->save();

            app(M07EventoAuditoriaRegistro::class)->registrar(
                'IMPORTACION_DESCARTADA',
                $actor->id,
                (int) $importacion->periodo_aporte_id,
                (int) $importacion->id,
                ['motivo' => $motivo],
                'importacion_descuento',
                (string) $importacion->id,
                M07OperacionBitacora::desdeIdempotencia(self::ACCION, $actor->id, 'importacion_descuento', $importacion->id, $clave),
                correlacionId: (string) $importacion->periodo_aporte_id,
            );

            $payload = $this->payload($importacion->fresh(['periodoAporte']));

            AporteIdempotencia::query()->create([
                'clave' => $clave,
                'actor_id' => $actor->id,
                'accion' => self::ACCION,
                'recurso_tipo' => 'importacion_descuento',
                'recurso_id' => $importacion->id,
                'http_status' => 200,
                'resultado' => $payload,
            ]);

            return [
                'status' => 200,
                'data' => $payload,
            ];
        });
    }

    /** @return array<string, mixed> */
    private function payload(ImportacionDescuento $importacion): array
    {
        $importacion->loadMissing('periodoAporte');

        return [
            'id' => $importacion->id,
            'periodo' => $importacion->periodoAporte?->periodo?->format('Y-m'),
            'estado' => $importacion->estado->value,
            'motivo_descarte' => $importacion->motivo_descarte,
            'descartado_at' => $importacion->descartado_at?->toIso8601String(),
            'periodo_version_vigente' => $importacion->periodoAporte?->version_vigente ?? 0,
        ];
    }
}