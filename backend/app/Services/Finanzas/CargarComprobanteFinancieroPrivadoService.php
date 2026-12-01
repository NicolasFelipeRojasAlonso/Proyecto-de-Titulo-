<?php

namespace App\Services\Finanzas;

use App\Enums\TipoComprobanteFinancieroM07;
use App\Models\ComprobanteFinancieroPrivado;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Support\ComprobanteCargaOperativo;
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

        return DB::transaction(function () use ($actor, $periodo, $tipo, $archivo, $clave) {
            $contenido = file_get_contents($archivo->getRealPath());
            if ($contenido === false) {
                throw new \DomainException('No se pudo leer el archivo enviado.');
            }

            $sha256 = hash('sha256', $contenido);
            $extension = $this->extensionValida($archivo);
            $mime = $this->mimeDetectado($archivo, $contenido);

            $registro = ComprobanteFinancieroPrivado::query()->create([
                'periodo_aporte_id' => $periodo->id,
                'tipo_comprobante' => $tipo,
                'ruta_interna' => 'pending',
                'nombre_original' => $this->nombreOriginalSeguro($archivo->getClientOriginalName()),
                'mime' => $mime,
                'extension' => $extension,
                'sha256' => $sha256,
                'tamanio_bytes' => strlen($contenido),
                'subido_por' => $actor->id,
            ]);

            $token = Str::lower(Str::random(40));
            $ruta = 'private/finanzas/comprobantes/archivos/'.$registro->id.'_'.$token.'.'.$extension;
            Storage::disk('local')->put($ruta, $contenido);
            $registro->update(['ruta_interna' => $ruta]);

            return [
                'documento_id' => (int) $registro->id,
                'tipo' => $tipo->tipoDescarga(),
                'nombre_original' => $registro->nombre_original,
                'mime' => $registro->mime,
                'tamanio_bytes' => (int) $registro->tamanio_bytes,
            ];
        });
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