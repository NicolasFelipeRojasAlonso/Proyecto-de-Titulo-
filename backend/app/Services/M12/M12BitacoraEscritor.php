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

    private const PRODUCTOR_M07 = 'M07';

    private const PRODUCTOR_M04 = 'M04';

    private const PRODUCTOR_M09 = 'M09';

    private const PRODUCTOR_M10 = 'M10';

    private const PRODUCTOR_M13 = 'M13';

    private const PRODUCTOR_M03 = 'M03';

    private const PRODUCTOR_M05 = 'M05';

    private const PRODUCTOR_M06 = 'M06';

    private const PRODUCTOR_M08 = 'M08';

    private const PRODUCTOR_M02 = 'M02';

    private const PRODUCTOR_M15 = 'M15';

    private const PRODUCTOR_M01 = 'M01';

    private static bool $falloForzadoPruebas = false;

    public static function forzarFalloEnPruebas(bool $fallo): void
    {
        self::$falloForzadoPruebas = $fallo;
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM01(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M01,
            'M01',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            null,
        );
    }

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
        return $this->agregar(
            self::PRODUCTOR_M11,
            'M11',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoM11Ref,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM07(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoM07Ref = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M07,
            'M07',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoM07Ref,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM04(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoRef = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M04,
            'M04',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoRef,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM09(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoRef = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M09,
            'M09',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoRef,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM10(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoRef = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M10,
            'M10',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoRef,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM13(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoRef = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M13,
            'M13',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoRef,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM03(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoRef = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M03,
            'M03',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoRef,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM05(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoRef = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M05,
            'M05',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoRef,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM06(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoRef = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M06,
            'M06',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoRef,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM02(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoRef = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M02,
            'M02',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoRef,
        );
    }

    public function agregarDesdeM08(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoRef = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M08,
            'M08',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoRef,
        );
    }

  /**
   * @param  array<string, mixed>  $cambio
   */
    public function agregarDesdeM14(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoRef = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            'M14_CONFIG',
            'M14',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoRef,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    public function agregarDesdeM15(
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad = null,
        ?string $entidadId = null,
        ?string $operacionId = null,
        int $secuencia = 1,
        ?string $correlacionId = null,
        ?string $eventoRef = null,
    ): M12BitacoraEvento {
        return $this->agregar(
            self::PRODUCTOR_M15,
            'M15',
            $accion,
            $actorId,
            $cambio,
            $tipoEntidad,
            $entidadId,
            $operacionId,
            $secuencia,
            $correlacionId,
            $eventoRef,
        );
    }

    /**
     * @param  array<string, mixed>  $cambio
     */
    private function agregar(
        string $productor,
        string $modulo,
        string $accion,
        int $actorId,
        array $cambio,
        ?string $tipoEntidad,
        ?string $entidadId,
        ?string $operacionId,
        int $secuencia,
        ?string $correlacionId,
        ?string $eventoRef,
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
                'productor' => $productor,
                'operacion_id' => $operacionId,
                'secuencia' => $secuencia,
                'correlacion_id' => $correlacionId,
                'modulo' => $modulo,
                'accion' => $accion,
                'tipo_entidad' => $tipoEntidad,
                'entidad_id' => $entidadId,
                'resultado' => 'CONFIRMADO',
                'actor_user_id' => $actorId,
                'version_esquema' => 1,
                'cambio' => $cambio,
                'registrado_at' => now('UTC'),
                'evento_m11_ref' => $eventoRef,
            ]);
        } catch (QueryException $e) {
            if (! $this->esViolacionUnicidad($e)) {
                throw $e;
            }
            $existente = M12BitacoraEvento::query()
                ->where('productor', $productor)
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
        foreach (['password', 'token', 'archivo', 'contenido', 'ruta_interna', 'sha256', 'sha256_archivo', 'cuenta', 'iban'] as $clave) {
            unset($cambio[$clave]);
        }
        array_walk_recursive($cambio, function (&$valor, $clave) {
            if (is_string($clave) && preg_match('/(run|sueldo|ip|ruta|cuenta)/i', $clave)) {
                $valor = '[omitido]';
            }
        });

        return $cambio;
    }

    private function esViolacionUnicidad(QueryException $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'unique') || str_contains($msg, 'constraint');
    }
}