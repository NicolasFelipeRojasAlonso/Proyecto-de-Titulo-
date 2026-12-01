<?php

namespace App\Services\Aportes;

use App\Models\ComprobanteFinancieroPrivado;
use App\Models\ImportacionDescuento;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use Illuminate\Support\Facades\Storage;

final class DocumentoPrivadoAporteResolver
{
    /**
     * @return array{
     *   tipo: string,
     *   periodo_aporte_id: int,
     *   importacion: ImportacionDescuento,
     *   ruta_interna: string,
     *   nombre_descarga: string,
     *   mime: string
     * }|null
     */
    public function resolver(int $documentoId, string $tipo): ?array
    {
        if (! TipoDocumentoAporteDescargable::valido($tipo)) {
            return null;
        }

        if ($this->esDocumentoBaseBloqueado($documentoId)) {
            return null;
        }

        if ($tipo === TipoDocumentoAporteDescargable::NOMINA_XLSX) {
            return $this->resolverNomina($documentoId);
        }

        if (TipoDocumentoAporteDescargable::esComprobanteFinanciero($tipo)) {
            return $this->resolverComprobante($documentoId, $tipo);
        }

        return null;
    }

    /**
     * @return array{
     *   tipo: string,
     *   periodo_aporte_id: int,
     *   importacion: ImportacionDescuento,
     *   ruta_interna: string,
     *   nombre_descarga: string,
     *   mime: string
     * }|null
     */
    private function resolverNomina(int $documentoId): ?array
    {
        $importacion = ImportacionDescuento::query()->find($documentoId);
        if ($importacion === null || ! Storage::disk('local')->exists($importacion->ruta_interna)) {
            return null;
        }

        return [
            'tipo' => TipoDocumentoAporteDescargable::NOMINA_XLSX,
            'periodo_aporte_id' => (int) $importacion->periodo_aporte_id,
            'importacion' => $importacion,
            'ruta_interna' => $importacion->ruta_interna,
            'nombre_descarga' => $this->nombreSeguro($importacion->nombre_original, 'nomina-'.$documentoId.'.xlsx'),
            'mime' => $importacion->mime ?: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];
    }

    /**
     * @return array{
     *   tipo: string,
     *   periodo_aporte_id: int,
     *   importacion: null,
     *   comprobante: ComprobanteFinancieroPrivado,
     *   ruta_interna: string,
     *   nombre_descarga: string,
     *   mime: string
     * }|null
     */
    private function resolverComprobante(int $documentoId, string $tipo): ?array
    {
        $registro = ComprobanteFinancieroPrivado::query()->find($documentoId);
        if ($registro === null || $registro->tipo_comprobante->tipoDescarga() !== $tipo) {
            return null;
        }

        if (! Storage::disk('local')->exists($registro->ruta_interna)) {
            return null;
        }

        return [
            'tipo' => $tipo,
            'periodo_aporte_id' => (int) $registro->periodo_aporte_id,
            'importacion' => null,
            'comprobante' => $registro,
            'ruta_interna' => $registro->ruta_interna,
            'nombre_descarga' => $this->nombreSeguro($registro->nombre_original, 'comprobante-'.$documentoId.'.'.$registro->extension),
            'mime' => $registro->mime,
        ];
    }

    private function esDocumentoBaseBloqueado(int $documentoId): bool
    {
        $ruta = (new FuenteBaseAporteSynth)->rutaDocumento($documentoId);

        return Storage::disk('local')->exists($ruta);
    }

    private function nombreSeguro(?string $original, string $fallback): string
    {
        $base = $original ? basename($original) : $fallback;
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '_', $base) ?? $fallback;

        return $base !== '' ? $base : $fallback;
    }
}