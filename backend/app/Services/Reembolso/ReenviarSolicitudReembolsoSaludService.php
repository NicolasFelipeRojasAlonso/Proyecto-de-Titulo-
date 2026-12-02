<?php

namespace App\Services\Reembolso;

use App\Enums\EstadoSolicitud;
use App\Http\Resources\SolicitudResource;
use App\Models\M11MutacionIdempotencia;
use App\Models\Solicitud;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudHistorial;
use App\Models\User;
use App\Services\M04\M04SaludCupoConflictoException;
use App\Services\M04\M04SaludCupoReservaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ReenviarSolicitudReembolsoSaludService
{
    private const ACCION_IDEMPOTENCIA = 'm04_salud_reenviar';

    public function __construct(
        private readonly DocumentoRequisitoService $documentos,
        private readonly M04SaludCupoReservaService $reservas,
        private readonly Pv10SubsanacionSinteticaPolicy $politica,
    ) {}

    /**
     * @param  list<array{tipo_requisito: string, archivo: UploadedFile}>  $adjuntosNuevos
     * @return array{status: int, body: array<string, mixed>}
     */
    public function ejecutar(
        User $user,
        string $folio,
        int $montoSolicitado,
        int $revisionExpedienteEsperada,
        int $evidenciaDeclaracionId,
        bool $declaracionSubsanacion,
        array $adjuntosNuevos,
        string $idempotencyKey,
        bool $confirmarRecorte = false,
        ?int $disponibleEsperadoClp = null,
    ): array {
        $clave = trim($idempotencyKey);
        if ($clave === '') {
            throw new HttpException(422, 'Idempotency-Key es obligatoria.');
        }

        $socio = $user->socio;
        if (! $socio) {
            throw new \DomainException('El usuario no tiene un perfil de socio asociado.');
        }

        $solicitud = Solicitud::query()
            ->where('folio', $folio)
            ->where('socio_id', $socio->id)
            ->with(['documentos', 'historial', 'socio.user'])
            ->first();
        if ($solicitud === null) {
            throw new HttpException(404);
        }

        $previo = $this->buscarIdempotencia($user, (int) $solicitud->id, $clave);
        if ($previo !== null) {
            return ['status' => (int) $previo->http_status, 'body' => $previo->resultado];
        }

        $this->politica->asegurarHabilitada();
        if ($solicitud->estado !== EstadoSolicitud::Observada) {
            throw new \DomainException('Solo puede reenviar solicitudes en estado observada.');
        }
        if (! $this->politica->dentroDeVentana($solicitud)) {
            throw new \DomainException('La ventana de subsanación sintética expiró para este expediente.');
        }
        if (! $declaracionSubsanacion) {
            throw new \DomainException('Debe aceptar la declaración de subsanación.');
        }
        $cfg = $this->politica->config();
        if ($evidenciaDeclaracionId !== $cfg['evidencia_declaracion_id']) {
            throw new \DomainException('La evidencia de declaración no coincide con la política vigente.');
        }
        if ((int) $solicitud->revision_expediente !== $revisionExpedienteEsperada) {
            throw new M04VersionExpedienteConflictoException(
                'VERSION_OBSOLETA',
                'La revisión del expediente cambió; recargue la ficha e intente de nuevo.',
                (int) $solicitud->revision_expediente,
            );
        }
        if ($montoSolicitado <= 0) {
            throw new \DomainException('El monto solicitado debe ser mayor a cero.');
        }

        foreach ($adjuntosNuevos as $adjunto) {
            $this->validarArchivo($adjunto['archivo']);
        }

        $anio = (int) $solicitud->fecha_prestacion->year;
        $preview = $this->reservas->previsualizar($socio, $anio, $montoSolicitado);
        if ($preview['monto_reservable_clp'] <= 0) {
            throw new \DomainException(
                'No dispone de cupo anual disponible; el expediente permanece observado hasta regularizar su saldo.',
            );
        }

        $docActuales = $solicitud->documentos->map(fn ($d) => ['tipo_requisito' => $d->tipo_requisito])->all();
        foreach ($adjuntosNuevos as $adjunto) {
            $docActuales = array_values(array_filter(
                $docActuales,
                fn ($row) => $row['tipo_requisito'] !== $adjunto['tipo_requisito'],
            ));
            $docActuales[] = ['tipo_requisito' => $adjunto['tipo_requisito']];
        }
        $faltantes = $this->documentos->faltantes((string) $solicitud->tipo_prestacion, $docActuales);
        if ($faltantes !== []) {
            throw new \DomainException('Faltan documentos obligatorios: '.implode(', ', $faltantes));
        }

        $operacionId = hash('sha256', 'M04|REENVIAR|'.$user->id.'|'.$solicitud->id.'|'.Str::uuid());

        try {
            return DB::transaction(function () use (
                $user,
                $socio,
                $solicitud,
                $montoSolicitado,
                $anio,
                $preview,
                $confirmarRecorte,
                $disponibleEsperadoClp,
                $operacionId,
                $adjuntosNuevos,
                $clave,
            ) {
                $solicitud->refresh();
                if ($solicitud->estado !== EstadoSolicitud::Observada) {
                    throw new \DomainException('La solicitud ya no está observada.');
                }

                $solicitud->monto_solicitado = $montoSolicitado;
                $solicitud->monto_aprobado = null;
                $solicitud->estado = EstadoSolicitud::Pendiente;
                $solicitud->revision_expediente = (int) $solicitud->revision_expediente + 1;
                $solicitud->save();

                $this->reservas->reabrirReservaEnTransaccion(
                    $socio,
                    $solicitud,
                    $anio,
                    $preview,
                    $confirmarRecorte,
                    $disponibleEsperadoClp,
                    $user,
                    $operacionId,
                );

                foreach ($adjuntosNuevos as $adjunto) {
                    $file = $adjunto['archivo'];
                    $path = $file->store("solicitudes/{$solicitud->id}", 'local');
                    SolicitudDocumento::query()->create([
                        'solicitud_id' => $solicitud->id,
                        'tipo_requisito' => $adjunto['tipo_requisito'],
                        'nombre_original' => $file->getClientOriginalName(),
                        'mime' => $file->getMimeType() ?? 'application/octet-stream',
                        'tamano_bytes' => $file->getSize() ?? 0,
                        'ruta_interna' => $path,
                    ]);
                }

                SolicitudHistorial::query()->create([
                    'solicitud_id' => $solicitud->id,
                    'user_id' => $user->id,
                    'accion' => 'reenviada',
                    'detalle' => 'Subsanación PV-10 sintética; reenvío a revisión',
                    'created_at' => now(),
                ]);

                $fresh = $solicitud->fresh(['documentos', 'historial', 'socio.user']);
                $body = ['data' => (new SolicitudResource($fresh))->resolve()];
                $this->persistirIdempotencia($user, $clave, (int) $solicitud->id, 200, $body);

                return ['status' => 200, 'body' => $body];
            });
        } catch (M04SaludCupoConflictoException $e) {
            throw $e;
        }
    }

    private function buscarIdempotencia(User $user, int $solicitudId, string $clave): ?M11MutacionIdempotencia
    {
        return M11MutacionIdempotencia::query()
            ->where('clave', $clave)
            ->where('actor_id', $user->id)
            ->where('accion', self::ACCION_IDEMPOTENCIA)
            ->where('recurso_tipo', 'solicitud_salud')
            ->where('recurso_id', $solicitudId)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function persistirIdempotencia(User $user, string $clave, int $solicitudId, int $status, array $body): void
    {
        M11MutacionIdempotencia::query()->create([
            'clave' => $clave,
            'actor_id' => $user->id,
            'accion' => self::ACCION_IDEMPOTENCIA,
            'recurso_tipo' => 'solicitud_salud',
            'recurso_id' => $solicitudId,
            'http_status' => $status,
            'resultado' => $body,
        ]);
    }

    private function validarArchivo(UploadedFile $file): void
    {
        $mime = $file->getMimeType();
        $permitidos = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png'];
        if (! in_array($mime, $permitidos, true)) {
            throw new \DomainException('Tipo de archivo no permitido. Use PDF, JPG o PNG.');
        }
        if (($file->getSize() ?? 0) > 8 * 1024 * 1024) {
            throw new \DomainException('Cada archivo debe pesar menos de 8 MB.');
        }
    }
}