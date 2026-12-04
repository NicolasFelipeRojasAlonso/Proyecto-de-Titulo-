<?php

namespace App\Services\Finanzas;

use App\Enums\TipoComprobanteFinancieroM07;
use App\Exceptions\AporteConflictoException;
use App\Models\AporteIdempotencia;
use App\Models\ComprobanteFinancieroPrivado;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Support\ComprobanteCargaOperativo;
use App\Support\ComprobanteCargaSolicitudHuella;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class CargarComprobanteFinancieroPrivadoService
{
    /**
     * @return array{
     *   documento_id: int,
     *   tipo: string,
     *   nombre_original: string,
     *   mime: string,
     *   tamanio_bytes: int
     * }
     */
    public function ejecutar(
        User $actor,
        PeriodoAporte $periodo,
        TipoComprobanteFinancieroM07 $tipo,
        UploadedFile $archivo,
        string $idempotencyKey,
    ): array {
        if (! ComprobanteCargaOperativo::disponible()) {
            throw new \DomainException('La carga de comprobantes no está habilitada en este entorno.');
        }

        $clave = trim($idempotencyKey);
        if ($clave === '' || strlen($clave) > 128) {
            throw new \DomainException('Idempotency-Key inválida.');
        }

        $this->validarArchivo($archivo);

        $contenido = file_get_contents($archivo->getRealPath());
        if ($contenido === false) {
            throw new \DomainException('No se pudo leer el archivo enviado.');
        }

        $archivoSha256 = hash('sha256', $contenido);
        $solicitudHuella = ComprobanteCargaSolicitudHuella::calcular($periodo->id, $tipo, $archivoSha256);

        $existente = $this->buscarIdempotencia($actor->id, $periodo->id, $clave);
        if ($existente !== null) {
            return $this->resolverDesdeIdempotencia($existente, $solicitudHuella);
        }

        $extension = $this->extensionValida($archivo);
        $mime = $this->mimeDetectado($archivo, $contenido);
        $nombreOriginal = $this->nombreOriginalSeguro($archivo->getClientOriginalName());

        try {
            return DB::transaction(function () use (
                $actor,
                $periodo,
                $tipo,
                $clave,
                $solicitudHuella,
                $contenido,
                $archivoSha256,
                $extension,
                $mime,
                $nombreOriginal,
            ) {
                PeriodoAporte::query()->whereKey($periodo->id)->lockForUpdate()->firstOrFail();

                $duplicado = $this->buscarIdempotencia($actor->id, $periodo->id, $clave);
                if ($duplicado !== null) {
                    return $this->resolverDesdeIdempotencia($duplicado, $solicitudHuella);
                }

                $registro = ComprobanteFinancieroPrivado::query()->create([
                    'periodo_aporte_id' => $periodo->id,
                    'tipo_comprobante' => $tipo,
                    'ruta_interna' => 'pending',
                    'nombre_original' => $nombreOriginal,
                    'mime' => $mime,
                    'extension' => $extension,
                    'sha256' => $archivoSha256,
                    'tamanio_bytes' => strlen($contenido),
                    'subido_por' => $actor->id,
                ]);

                $token = Str::lower(Str::random(40));
                $ruta = 'private/finanzas/comprobantes/archivos/'.$registro->id.'_'.$token.'.'.$extension;

                $rutaDescartable = $ruta;
                try {
                    $guardado = Storage::disk('local')->put($ruta, $contenido);
                    if ($guardado !== true) {
                        throw new \RuntimeException('Almacenamiento rechazó el archivo.');
                    }
                    $registro->update(['ruta_interna' => $ruta]);
                    $rutaDescartable = null;
                } catch (\Throwable $e) {
                    $registro->delete();
                    if ($rutaDescartable !== null && Storage::disk('local')->exists($rutaDescartable)) {
                        Storage::disk('local')->delete($rutaDescartable);
                    }

                    throw new \DomainException('No se pudo almacenar el comprobante. Intente nuevamente.');
                }

                $payload = $this->payloadCarga($registro->fresh(), $tipo);

                try {
                    AporteIdempotencia::query()->create([
                        'clave' => $clave,
                        'actor_id' => $actor->id,
                        'accion' => ComprobanteCargaSolicitudHuella::ACCION_IDEMPOTENCIA,
                        'recurso_tipo' => 'periodo_aporte',
                        'recurso_id' => $periodo->id,
                        'http_status' => 201,
                        'resultado' => [
                            'solicitud_huella' => $solicitudHuella,
                            'carga' => $payload,
                        ],
                    ]);
                } catch (QueryException) {
                    $this->limpiarRegistroSiHuerfano($registro, $ruta);

                    $carrera = $this->buscarIdempotencia($actor->id, $periodo->id, $clave);
                    if ($carrera !== null) {
                        return $this->resolverDesdeIdempotencia($carrera, $solicitudHuella);
                    }

                    throw $e;
                }

                return $payload;
            });
        } catch (AporteConflictoException $e) {
            throw $e;
        }
    }

    /**
     * @return array{
     *   documento_id: int,
     *   tipo: string,
     *   nombre_original: string,
     *   mime: string,
     *   tamanio_bytes: int
     * }
     */
    private function resolverDesdeIdempotencia(AporteIdempotencia $fila, string $solicitudHuella): array
    {
        $guardada = $fila->resultado['solicitud_huella'] ?? null;
        if ($guardada !== null && $guardada !== $solicitudHuella) {
            throw new AporteConflictoException(
                'IDEMPOTENCIA_CONFLICTO',
                'La clave idempotente ya fue usada con otra solicitud.',
            );
        }

        $carga = $fila->resultado['carga'] ?? null;
        if (! is_array($carga) || ! isset($carga['documento_id'])) {
            throw new \RuntimeException('Registro idempotente de carga incompleto.');
        }

        return $carga;
    }

    private function buscarIdempotencia(int $actorId, int $periodoId, string $clave): ?AporteIdempotencia
    {
        return AporteIdempotencia::query()
            ->where('actor_id', $actorId)
            ->where('accion', ComprobanteCargaSolicitudHuella::ACCION_IDEMPOTENCIA)
            ->where('recurso_tipo', 'periodo_aporte')
            ->where('recurso_id', $periodoId)
            ->where('clave', $clave)
            ->first();
    }

    private function limpiarRegistroSiHuerfano(ComprobanteFinancieroPrivado $registro, string $ruta): void
    {
        if (Storage::disk('local')->exists($ruta)) {
            Storage::disk('local')->delete($ruta);
        }
        if (ComprobanteFinancieroPrivado::query()->whereKey($registro->id)->exists()) {
            ComprobanteFinancieroPrivado::query()->whereKey($registro->id)->delete();
        }
    }

    /**
     * @return array{
     *   documento_id: int,
     *   tipo: string,
     *   nombre_original: string,
     *   mime: string,
     *   tamanio_bytes: int
     * }
     */
    private function payloadCarga(ComprobanteFinancieroPrivado $registro, TipoComprobanteFinancieroM07 $tipo): array
    {
        return [
            'documento_id' => (int) $registro->id,
            'tipo' => $tipo->tipoDescarga(),
            'nombre_original' => $registro->nombre_original,
            'mime' => $registro->mime,
            'tamanio_bytes' => (int) $registro->tamanio_bytes,
        ];
    }

    private function validarArchivo(UploadedFile $archivo): void
    {
        $max = (int) config('bienestar.aportes.comprobantes_financieros.max_bytes', 2 * 1024 * 1024);
        $size = $archivo->getSize() ?? 0;
        if ($size < 1 || $size > $max) {
            throw new \DomainException('El archivo excede el tamaño máximo permitido para comprobantes.');
        }

        $extension = strtolower($archivo->getClientOriginalExtension() ?? '');
        $extensiones = config('bienestar.aportes.comprobantes_financieros.extensiones', []);
        if (! in_array($extension, $extensiones, true)) {
            throw new \DomainException('Extensión de archivo no permitida.');
        }
    }

    private function extensionValida(UploadedFile $archivo): string
    {
        $extension = strtolower($archivo->getClientOriginalExtension() ?? 'bin');
        $extensiones = config('bienestar.aportes.comprobantes_financieros.extensiones', []);
        if (! in_array($extension, $extensiones, true)) {
            throw new \DomainException('Extensión de archivo no permitida.');
        }

        return $extension === 'jpeg' ? 'jpg' : $extension;
    }

    private function mimeDetectado(UploadedFile $archivo, string $contenido): string
    {
        $permitidos = config('bienestar.aportes.comprobantes_financieros.mimes', []);
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectado = $finfo->buffer($contenido) ?: '';
        $cliente = $archivo->getMimeType() ?? '';

        $candidato = in_array($detectado, $permitidos, true) ? $detectado : $cliente;
        if (! in_array($candidato, $permitidos, true)) {
            throw new \DomainException('Tipo MIME no permitido para comprobantes financieros.');
        }

        return $candidato;
    }

    private function nombreOriginalSeguro(string $nombre): string
    {
        $base = basename($nombre);
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '_', $base) ?? 'comprobante';

        return $base !== '' ? mb_substr($base, 0, 180) : 'comprobante.pdf';
    }
}