<?php

namespace App\Services\M11\Politicas;

use App\Enums\AlcanceM11;
use App\Enums\EstadoOcupacionDirectiva;
use App\Exceptions\M11ConflictoException;
use App\Models\M11MutacionIdempotencia;
use App\Models\User;
use App\Services\M11\AutorizacionCapacidadM11;
use App\Services\M11\Cupos\M11EventoAuditoriaRegistro;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class PoliticaAccesoService
{
    public const ACCION_CREAR_BORRADOR = 'POLITICA_BORRADOR_CREAR';

    public const ACCION_PUBLICAR = 'POLITICA_PUBLICAR';

    public const RECURSO_TIPO = 'politica_acceso';

    private const PERMISO_EDITAR = 'seguridad.politica.editar';

    private const PERMISO_PUBLICAR = 'seguridad.politica.publicar';

    private const TIPO_EVIDENCIA = 'POLITICA_PUBLICAR';

    private const CUPO_PRESIDENCIA = 1;

    private const ROL_ADMIN = 'ADMIN_COMITE';

    public function __construct(
        private readonly AutorizacionCapacidadM11 $autorizacion,
        private readonly M11EventoAuditoriaRegistro $auditoria,
    ) {}

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function crearBorrador(
        User $actor,
        int $versionControl,
        string $motivo,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $this->validarClaveIdempotencia($idempotencyKey);
        $motivo = $this->normalizarMotivo($motivo);
        $huella = M11PoliticaSolicitudHuella::crearBorrador($versionControl, $motivo);
        $previo = $this->buscarIdempotencia($actor, self::ACCION_CREAR_BORRADOR, 0, $idempotencyKey);
        if ($previo !== null) {
            return $this->respuestaIdempotente($previo, $huella, $actor, self::PERMISO_EDITAR);
        }

        return DB::transaction(function () use ($actor, $versionControl, $motivo, $idempotencyKey, $huella, $ahoraUtc) {
            $this->assertAutorizado($actor, self::PERMISO_EDITAR, $ahoraUtc);
            $this->bloquearControl($versionControl);
            $vigenteId = $this->obligarPoliticaVigenteId();

            $borradorAbierto = DB::table('politicas_acceso')->where('estado', 'BORRADOR')->lockForUpdate()->first();
            if ($borradorAbierto) {
                throw new M11ConflictoException('BORRADOR_ABIERTO', 'Ya existe un borrador de política.');
            }

            $nuevaVersion = (int) DB::table('politicas_acceso')->max('version') + 1;
            $nuevoId = DB::table('politicas_acceso')->insertGetId([
                'version' => $nuevaVersion,
                'estado' => 'BORRADOR',
                'evidencia_id' => null,
                'motivo' => $motivo,
                'creado_por' => $actor->id,
                'publicado_por' => null,
                'publicado_at' => null,
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->copiarMatriz((int) $vigenteId, $nuevoId);

            $nuevaVersionControl = $this->incrementarControl();
            $this->auditoria->registrar('POLITICA_BORRADOR_CREADA', $actor->id, null, null, $nuevaVersionControl, [
                'politica_borrador_id' => $nuevoId,
                'copiada_desde' => $vigenteId,
                'motivo' => $motivo,
            ]);

            $body = [
                'data' => [
                    'politica_id' => $nuevoId,
                    'version' => $nuevaVersion,
                    'revision' => 1,
                    'estado' => 'BORRADOR',
                    'version_control' => $nuevaVersionControl,
                ],
            ];
            $this->persistirIdempotencia($actor, $idempotencyKey, self::ACCION_CREAR_BORRADOR, 0, 201, $body, $huella);

            return ['status' => 201, 'body' => $body];
        });
    }

    /**
     * @param  array{
     *   rol_permisos_agregar?: list<array{rol_codigo: string, permiso_codigo: string, alcance: string}>,
     *   rol_permisos_quitar?: list<array{rol_codigo: string, permiso_codigo: string}>
     * }  $cambios
     * @return array{status: int, body: array<string, mixed>}
     */
    public function actualizarBorrador(
        User $actor,
        int $politicaId,
        int $versionControl,
        int $revisionEsperada,
        array $cambios,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        return DB::transaction(function () use ($actor, $politicaId, $versionControl, $revisionEsperada, $cambios, $ahoraUtc) {
            $this->assertAutorizado($actor, self::PERMISO_EDITAR, $ahoraUtc);
            $this->bloquearControl($versionControl);
            $politica = DB::table('politicas_acceso')->where('id', $politicaId)->lockForUpdate()->first();
            if (! $politica || $politica->estado !== 'BORRADOR') {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'La política no es un borrador editable.');
            }
            if ((int) $politica->revision !== $revisionEsperada) {
                throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión del borrador no coincide.');
            }

            $this->aplicarCambios((int) $politica->id, $cambios);
            $nuevaRevision = $revisionEsperada + 1;
            DB::table('politicas_acceso')->where('id', $politicaId)->update([
                'revision' => $nuevaRevision,
                'updated_at' => now(),
            ]);
            $nuevaVersionControl = $this->incrementarControl();
            $this->auditoria->registrar('POLITICA_BORRADOR_EDITADA', $actor->id, null, null, $nuevaVersionControl, [
                'politica_id' => $politicaId,
                'revision_anterior' => $revisionEsperada,
                'revision_nueva' => $nuevaRevision,
            ]);

            return [
                'status' => 200,
                'body' => [
                    'data' => [
                        'politica_id' => $politicaId,
                        'revision' => $nuevaRevision,
                        'version_control' => $nuevaVersionControl,
                    ],
                ],
            ];
        });
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function publicar(
        User $actor,
        int $politicaId,
        int $versionControl,
        int $revisionEsperada,
        int $evidenciaId,
        string $motivo,
        string $idempotencyKey,
        ?CarbonInterface $ahoraUtc = null,
    ): array {
        $this->validarClaveIdempotencia($idempotencyKey);
        $motivo = $this->normalizarMotivo($motivo);
        $huella = M11PoliticaSolicitudHuella::publicar($versionControl, $politicaId, $revisionEsperada, $evidenciaId, $motivo);
        $previo = $this->buscarIdempotencia($actor, self::ACCION_PUBLICAR, $politicaId, $idempotencyKey);
        if ($previo !== null) {
            return $this->respuestaIdempotente($previo, $huella, $actor, self::PERMISO_PUBLICAR);
        }

        $this->assertEvidenciaPublicacion($evidenciaId);

        return DB::transaction(function () use (
            $actor,
            $politicaId,
            $versionControl,
            $revisionEsperada,
            $evidenciaId,
            $motivo,
            $idempotencyKey,
            $huella,
            $ahoraUtc,
        ) {
            $this->assertAutorizado($actor, self::PERMISO_PUBLICAR, $ahoraUtc);
            $control = $this->bloquearControl($versionControl);
            $vigenteId = (int) $control->politica_vigente_id;
            if ($vigenteId < 1) {
                throw new M11ConflictoException('POLITICA_PENDIENTE', 'No hay política vigente.');
            }

            $borrador = DB::table('politicas_acceso')->where('id', $politicaId)->lockForUpdate()->first();
            if (! $borrador || $borrador->estado !== 'BORRADOR') {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'Solo se puede publicar un borrador.');
            }
            if ((int) $borrador->revision !== $revisionEsperada) {
                throw new M11ConflictoException('VERSION_OBSOLETA', 'La revisión del borrador no coincide.');
            }

            $this->validarMatrizPublicable((int) $borrador->id);
            $this->validarTitularAdministrativoOperativo((int) $borrador->id, $ahoraUtc);

            DB::table('politicas_acceso')->where('id', $vigenteId)->update([
                'estado' => 'RETIRADA',
                'updated_at' => now(),
            ]);
            DB::table('politicas_acceso')->where('id', $politicaId)->update([
                'estado' => 'VIGENTE',
                'evidencia_id' => $evidenciaId,
                'motivo' => $motivo,
                'publicado_por' => $actor->id,
                'publicado_at' => now('UTC'),
                'updated_at' => now(),
            ]);

            $nuevaVersionControl = (int) $control->version + 1;
            DB::table('acceso_control')->where('id', 1)->update([
                'politica_vigente_id' => $politicaId,
                'version' => $nuevaVersionControl,
                'updated_at' => now(),
            ]);

            $this->auditoria->registrar('POLITICA_PUBLICADA', $actor->id, self::CUPO_PRESIDENCIA, null, $nuevaVersionControl, [
                'politica_anterior_id' => $vigenteId,
                'politica_nueva_id' => $politicaId,
                'evidencia_id' => $evidenciaId,
                'motivo' => $motivo,
                'delegaciones_historicas_politica_id' => $vigenteId,
            ]);

            $body = [
                'data' => [
                    'politica_vigente_id' => $politicaId,
                    'politica_retirada_id' => $vigenteId,
                    'version' => (int) $borrador->version,
                    'version_control' => $nuevaVersionControl,
                ],
            ];
            $this->persistirIdempotencia($actor, $idempotencyKey, self::ACCION_PUBLICAR, $politicaId, 200, $body, $huella);

            return ['status' => 200, 'body' => $body];
        });
    }

    private function copiarMatriz(int $origenId, int $destinoId): void
    {
        foreach (DB::table('politica_cupo_rol')->where('politica_id', $origenId)->get() as $r) {
            DB::table('politica_cupo_rol')->insert([
                'politica_id' => $destinoId,
                'numero_cupo' => $r->numero_cupo,
                'rol_id' => $r->rol_id,
            ]);
        }
        foreach (DB::table('rol_permiso')->where('politica_id', $origenId)->get() as $r) {
            DB::table('rol_permiso')->insert([
                'politica_id' => $destinoId,
                'rol_id' => $r->rol_id,
                'permiso_id' => $r->permiso_id,
                'alcance' => $r->alcance,
            ]);
        }
        foreach (DB::table('politica_delegable')->where('politica_id', $origenId)->get() as $r) {
            DB::table('politica_delegable')->insert([
                'politica_id' => $destinoId,
                'numero_cupo' => $r->numero_cupo,
                'permiso_id' => $r->permiso_id,
                'alcance_maximo' => $r->alcance_maximo,
            ]);
        }
    }

    /**
     * @param  array{
     *   rol_permisos_agregar?: list<array{rol_codigo: string, permiso_codigo: string, alcance: string}>,
     *   rol_permisos_quitar?: list<array{rol_codigo: string, permiso_codigo: string}>
     * }  $cambios
     */
    private function aplicarCambios(int $politicaId, array $cambios): void
    {
        foreach ($cambios['rol_permisos_quitar'] ?? [] as $fila) {
            $rolId = $this->idRol($fila['rol_codigo']);
            $permId = $this->idPermiso($fila['permiso_codigo']);
            DB::table('rol_permiso')
                ->where('politica_id', $politicaId)
                ->where('rol_id', $rolId)
                ->where('permiso_id', $permId)
                ->delete();
        }
        foreach ($cambios['rol_permisos_agregar'] ?? [] as $fila) {
            $alcance = AlcanceM11::tryFromString($fila['alcance']);
            if ($alcance === null) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'Alcance inválido en cambio de matriz.');
            }
            $rolId = $this->idRol($fila['rol_codigo']);
            $permId = $this->idPermiso($fila['permiso_codigo']);
            $this->validarEntradaRolPermiso($fila['rol_codigo'], $fila['permiso_codigo'], $alcance, $politicaId);
            DB::table('rol_permiso')->updateOrInsert(
                ['politica_id' => $politicaId, 'rol_id' => $rolId, 'permiso_id' => $permId],
                ['alcance' => $alcance->value],
            );
        }
    }

    private function validarEntradaRolPermiso(string $rolCodigo, string $permisoCodigo, AlcanceM11 $alcance, int $politicaId): void
    {
        $perm = DB::table('permisos')->where('codigo', $permisoCodigo)->first();
        if (! $perm) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Permiso desconocido.');
        }
        $admisibles = json_decode($perm->alcances_admisibles ?? '[]', true);
        if (is_array($admisibles) && $admisibles !== [] && ! in_array($alcance->value, $admisibles, true)) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Alcance no admisible para el permiso.');
        }
        if ($perm->reservado && $rolCodigo !== self::ROL_ADMIN) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Permiso reservado solo para administración.');
        }
        $rolId = $this->idRol($rolCodigo);
        $vinculo = DB::table('politica_cupo_rol')
            ->where('politica_id', $politicaId)
            ->where('rol_id', $rolId)
            ->exists();
        if (! $vinculo) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El rol no está asignado a ningún cupo en la política.');
        }
    }

    private function validarMatrizPublicable(int $politicaId): void
    {
        $adminEnCupo1 = DB::table('politica_cupo_rol as pcr')
            ->join('roles as r', 'r.id', '=', 'pcr.rol_id')
            ->where('pcr.politica_id', $politicaId)
            ->where('pcr.numero_cupo', self::CUPO_PRESIDENCIA)
            ->where('r.codigo', self::ROL_ADMIN)
            ->exists();
        if (! $adminEnCupo1) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Debe existir ADMIN_COMITE en el cupo 1.');
        }

        $permisos = DB::table('permisos')->get()->keyBy('id');
        $roles = DB::table('roles')->pluck('codigo', 'id');
        $cuposPorRol = DB::table('politica_cupo_rol')
            ->where('politica_id', $politicaId)
            ->get()
            ->groupBy('rol_id')
            ->map(fn ($filas) => $filas->pluck('numero_cupo')->all());

        foreach (DB::table('rol_permiso')->where('politica_id', $politicaId)->get() as $rp) {
            $perm = $permisos->get((int) $rp->permiso_id);
            $rolCodigo = $roles[(int) $rp->rol_id] ?? '';
            if (! $perm) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'Matriz con permiso desconocido.');
            }
            $alcance = AlcanceM11::tryFromString($rp->alcance);
            if ($alcance === null) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'Alcance inválido en la matriz.');
            }
            $admisibles = json_decode($perm->alcances_admisibles ?? '[]', true);
            if (is_array($admisibles) && $admisibles !== [] && ! in_array($alcance->value, $admisibles, true)) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'Matriz con alcance no admisible.');
            }
            if ($perm->reservado) {
                $cupos = $cuposPorRol[(int) $rp->rol_id] ?? [];
                if ($rolCodigo !== self::ROL_ADMIN || ! in_array(self::CUPO_PRESIDENCIA, $cupos, true)) {
                    throw new M11ConflictoException('ESTADO_INVALIDO', 'Facultad reservada mal asignada.');
                }
            }
            if ($rolCodigo === self::ROL_ADMIN) {
                $cupos = $cuposPorRol[(int) $rp->rol_id] ?? [];
                if (count(array_filter($cupos, fn ($c) => (int) $c !== self::CUPO_PRESIDENCIA)) > 0) {
                    throw new M11ConflictoException('ESTADO_INVALIDO', 'ADMIN_COMITE solo puede asignarse al cupo 1.');
                }
            }
        }
    }

    private function validarTitularAdministrativoOperativo(int $politicaId, ?CarbonInterface $ahoraUtc): void
    {
        $cupo = DB::table('cupos_directivos')->where('numero', self::CUPO_PRESIDENCIA)->first();
        if (! $cupo?->usuario_vigente_id || ! $cupo->ocupacion_vigente_id) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'No hay titular en el cupo 1.');
        }
        $ocupacion = DB::table('ocupaciones_directivas')->where('id', $cupo->ocupacion_vigente_id)->first();
        if (! $ocupacion || $ocupacion->estado !== EstadoOcupacionDirectiva::Habilitado->value) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El titular del cupo 1 no está habilitado.');
        }
        $adminRolId = $this->idRol(self::ROL_ADMIN);
        $tieneRol = DB::table('usuario_rol')
            ->where('ocupacion_id', $ocupacion->id)
            ->where('rol_id', $adminRolId)
            ->whereNull('revocado_at')
            ->exists();
        if (! $tieneRol) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El titular del cupo 1 no ostenta ADMIN_COMITE.');
        }
        $requeridos = ['seguridad.cupo.consultar', self::PERMISO_PUBLICAR];
        foreach ($requeridos as $codigo) {
            $ok = DB::table('rol_permiso as rp')
                ->join('permisos as p', 'p.id', '=', 'rp.permiso_id')
                ->where('rp.politica_id', $politicaId)
                ->where('rp.rol_id', $adminRolId)
                ->where('p.codigo', $codigo)
                ->exists();
            if (! $ok) {
                throw new M11ConflictoException('ESTADO_INVALIDO', 'La nueva matriz no conserva capacidad administrativa mínima.');
            }
        }
    }

    private function assertEvidenciaPublicacion(int $evidenciaId): void
    {
        $fila = DB::table('m11_evidencias_acto')->where('id', $evidenciaId)->first();
        if (! $fila || $fila->tipo_acto !== self::TIPO_EVIDENCIA || $fila->estado !== 'AUTORIZADO') {
            throw new M11ConflictoException('EVIDENCIA_INVALIDA', 'Evidencia de publicación no autorizada.');
        }
    }

    private function obligarPoliticaVigenteId(): int
    {
        $control = DB::table('acceso_control')->where('id', 1)->first();
        if (! $control?->politica_vigente_id) {
            throw new M11ConflictoException('POLITICA_PENDIENTE', 'No hay política vigente.');
        }
        $vigente = DB::table('politicas_acceso')
            ->where('id', $control->politica_vigente_id)
            ->where('estado', 'VIGENTE')
            ->first();
        if (! $vigente) {
            throw new M11ConflictoException('POLITICA_PENDIENTE', 'La política vigente no está disponible.');
        }

        return (int) $vigente->id;
    }

    private function bloquearControl(int $versionEsperada): object
    {
        $control = DB::table('acceso_control')->where('id', 1)->lockForUpdate()->first();
        if (! $control || (int) $control->version !== $versionEsperada) {
            throw new M11ConflictoException('VERSION_OBSOLETA', 'La versión de control no coincide.');
        }

        return $control;
    }

    private function incrementarControl(): int
    {
        $control = DB::table('acceso_control')->where('id', 1)->lockForUpdate()->first();
        $nueva = (int) $control->version + 1;
        DB::table('acceso_control')->where('id', 1)->update([
            'version' => $nueva,
            'updated_at' => now(),
        ]);

        return $nueva;
    }

    private function idRol(string $codigo): int
    {
        $id = DB::table('roles')->where('codigo', $codigo)->value('id');
        if (! $id) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Rol desconocido.');
        }

        return (int) $id;
    }

    private function idPermiso(string $codigo): int
    {
        $id = DB::table('permisos')->where('codigo', $codigo)->value('id');
        if (! $id) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Permiso desconocido.');
        }

        return (int) $id;
    }

    private function validarClaveIdempotencia(string $clave): void
    {
        $clave = trim($clave);
        if ($clave === '' || strlen($clave) > 128) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'Idempotency-Key inválida.');
        }
    }

    private function normalizarMotivo(string $motivo): string
    {
        $motivo = trim($motivo);
        if ($motivo === '' || strlen($motivo) > 500) {
            throw new M11ConflictoException('ESTADO_INVALIDO', 'El motivo es obligatorio (máx. 500 caracteres).');
        }

        return $motivo;
    }

    private function assertAutorizado(User $actor, string $permiso, ?CarbonInterface $ahoraUtc): void
    {
        if (! $this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Global, [], $ahoraUtc)) {
            abort(403);
        }
    }

    private function buscarIdempotencia(User $actor, string $accion, int $recursoId, string $clave): ?M11MutacionIdempotencia
    {
        return M11MutacionIdempotencia::query()
            ->where('actor_id', $actor->id)
            ->where('accion', $accion)
            ->where('recurso_tipo', self::RECURSO_TIPO)
            ->where('recurso_id', $recursoId)
            ->where('clave', trim($clave))
            ->first();
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function respuestaIdempotente(
        M11MutacionIdempotencia $previo,
        string $huella,
        User $actor,
        string $permiso,
    ): array {
        $guardada = $previo->resultado['solicitud_huella'] ?? null;
        if ($guardada !== null && $guardada !== $huella) {
            throw new M11ConflictoException(
                'IDEMPOTENCIA_CONFLICTO',
                'La clave idempotente ya fue usada con otra solicitud.',
            );
        }
        if (! $this->autorizacion->autorizar($actor, $permiso, AlcanceM11::Global)) {
            abort(403);
        }
        $body = $previo->resultado;
        unset($body['solicitud_huella']);

        return ['status' => (int) $previo->http_status, 'body' => $body];
    }

    /**
     * @param  array<string, mixed>  $cuerpo
     */
    private function persistirIdempotencia(
        User $actor,
        string $clave,
        string $accion,
        int $recursoId,
        int $httpStatus,
        array $cuerpo,
        string $huella,
    ): void {
        M11MutacionIdempotencia::query()->create([
            'clave' => trim($clave),
            'actor_id' => $actor->id,
            'accion' => $accion,
            'recurso_tipo' => self::RECURSO_TIPO,
            'recurso_id' => $recursoId,
            'http_status' => $httpStatus,
            'resultado' => array_merge($cuerpo, ['solicitud_huella' => $huella]),
        ]);
    }
}