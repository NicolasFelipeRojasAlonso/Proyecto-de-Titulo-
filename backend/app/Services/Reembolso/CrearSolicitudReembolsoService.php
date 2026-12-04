<?php

namespace App\Services\Reembolso;

use App\Enums\EstadoSolicitud;
use App\Models\Socio;
use App\Models\Solicitud;
use App\Models\SolicitudDocumento;
use App\Models\SolicitudHistorial;
use App\Models\User;
use App\Services\M04\M04SaludCupoConflictoException;
use App\Services\M04\M04SaludCupoReservaService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CrearSolicitudReembolsoService
{
    public function __construct(
        private readonly DocumentoRequisitoService $documentos,
        private readonly M04SaludCupoReservaService $reservas,
    ) {}

    /**
     * @param  list<array{tipo_requisito: string, archivo: UploadedFile}>  $adjuntos
     */
    public function ejecutar(
        User $user,
        string $tipoPrestacion,
        string $fechaPrestacion,
        int $montoSolicitado,
        string $prevision,
        array $adjuntos,
        bool $confirmarRecorte = false,
        ?int $disponibleEsperadoClp = null,
    ): Solicitud {
        $socio = $user->socio;
        if (! $socio) {
            throw new \DomainException('El usuario no tiene un perfil de socio asociado.');
        }

        if (! ReglasReembolso::cumpleCarencia($socio->fecha_ingreso)) {
            throw new \DomainException('Debe cumplir seis meses de antigüedad para solicitar reembolsos de salud.');
        }

        $fecha = Carbon::parse($fechaPrestacion)->startOfDay();
        if (! ReglasReembolso::dentroDePlazo($fecha)) {
            throw new \DomainException('La fecha de la prestación supera el plazo de 30 días corridos.');
        }

        $anio = (int) $fecha->year;
        $preview = $this->reservas->previsualizar($socio, $anio, $montoSolicitado);
        if ($preview['monto_reservable_clp'] <= 0) {
            throw new \DomainException('No dispone de cupo anual suficiente para esta solicitud.');
        }

        $docPayload = array_map(fn ($a) => ['tipo_requisito' => $a['tipo_requisito']], $adjuntos);
        $faltantes = $this->documentos->faltantes($tipoPrestacion, $docPayload);
        if ($faltantes !== []) {
            throw new \DomainException('Faltan documentos obligatorios: '.implode(', ', $faltantes));
        }

        foreach ($adjuntos as $adjunto) {
            $this->validarArchivo($adjunto['archivo']);
        }

        $operacionId = hash('sha256', 'M04|ENVIAR|'.$user->id.'|'.Str::uuid());

        try {
            return DB::transaction(function () use (
                $user,
                $socio,
                $tipoPrestacion,
                $fecha,
                $anio,
                $montoSolicitado,
                $prevision,
                $adjuntos,
                $preview,
                $confirmarRecorte,
                $disponibleEsperadoClp,
                $operacionId,
            ) {
            $solicitud = Solicitud::query()->create([
                'socio_id' => $socio->id,
                'folio' => 'TMP',
                'tipo_prestacion' => $tipoPrestacion,
                'fecha_prestacion' => $fecha,
                'monto_solicitado' => $montoSolicitado,
                'prevision' => $prevision,
                'estado' => EstadoSolicitud::Pendiente,
            ]);

            $solicitud->folio = str_pad((string) $solicitud->id, 6, '0', STR_PAD_LEFT);
            $solicitud->save();

            $this->reservas->crearReservaEnTransaccion(
                $socio,
                $solicitud,
                $anio,
                $preview,
                $confirmarRecorte,
                $disponibleEsperadoClp,
                $user,
                $operacionId,
            );

            foreach ($adjuntos as $adjunto) {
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
                'accion' => 'creada',
                'detalle' => 'Solicitud ingresada por el socio',
                'created_at' => now(),
            ]);

            return $solicitud->fresh(['documentos', 'historial', 'socio.user']);
            });
        } catch (M04SaludCupoConflictoException $e) {
            throw $e;
        }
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