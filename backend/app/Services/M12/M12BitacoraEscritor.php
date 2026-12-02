<?php

namespace App\Services\M12;

use App\Models\M12BitacoraEvento;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

/**
 * Escritor append-only M12 (contrato p. 10–11). Sin credenciales ni contenido de respaldos.
 */
final class M12BitacoraEscritor
{
    private const PRODUCTOR_M11 = 'M11';

    private static bool $falloForzadoPruebas = false;

    public static function forzarFalloEnPruebas(bool $fallo): void
    {
        self::$falloForzadoPruebas = $fallo;
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM11(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoM11Ref = null,
    ): M12BitacoraEvento {
        if (self::$falloForzadoPruebas) {
            throw new \RuntimeException('Fallo simulado de escritura M12.');
        }

        $operacionId ??= (string) Str::uuid();
        $correlacionId ??= (string) Str::uuid();
        $cambio = $this->sanitizarCambio($cambio);

        $eventId = (string) Str::uuid();

        try {
            return M12BitacoraEvento::query()->create([
                'event_id' => $eventId,
                'productor' => self::PRODUCTOR_M11,
                'operacion_id' => $operacionId,
                'secuencia' => $secuencia,
                'correlacion_id' => $correlacionId,
                'modulo' => 'M11',
                'accion' => $accion,
                'tipo_entidad' => $tipoEntidad,
                'entidad_id' => $entidadId,
                'resultado' => 'CONFIRMADO',
                'actor_user_id' => $actorId,
                'version_esquema' => 1,
                'cambio' => $cambio,
                'registrado_at' => now('UTC'),
                'evento_m11_ref' => $eventoM11Ref,
            ]);
        } catch (QueryException $e) {
            if (! $this->esViolacionUnicidad($e)) {
                throw $e;
            }
            $existente = M12BitacoraEvento::query()
                ->where('productor', self::PRODUCTOR_M11)
                ->where('operacion_id', $operacionId)
                ->where('secuencia', $secuencia)
                ->first();
            if ($existente === null) {
                throw $e;
            }

            return $existente;
        }
    }

    /**
     * @param  array<string, mixed>  $cambio
     * @return array<string, mixed>
     */
    private function sanitizarCambio(array $cambio): array
    {
        unset($cambio['password'], $cambio['token'], $cambio['archivo'], $cambio['contenido']);

        return $cambio;
    }

    private function esViolacionUnicidad(QueryException $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'unique') || str_contains($msg, 'constraint');
    }
}