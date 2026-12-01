<?php

namespace App\Services\Aportes;

use App\Models\AbonoAporte;
use App\Models\ImportacionDescuento;
use App\Models\RegularizacionAporte;
use App\Services\Aportes\Fuentes\FuenteBaseAporteSynth;
use App\Services\Finanzas\ComprobantePrivadoService;
use Illuminate\Support\Facades\Storage;

final class DocumentoPrivadoAporteResolver
{
    public function __construct(
        private readonly ComprobantePrivadoService $comprobantes,
    ) {}

    /**
     * @return array{
     *   tipo: string,
     *   periodo_aporte_id: int,
     *   importacion?: ImportacionDescuento,
     *   ruta_interna: string,
     *   nombre_descarga: string,
     *   mime: string
     * }|null
     */
    public function resolver(int $documentoId): ?array
    {
        if ($this->esDocumentoBaseBloqueado($documentoId)) {
            return null;
        }

        $importacion = ImportacionDescuento::query()->find($documentoId);
        if ($importacion && Storage::disk('local')->exists($importacion->ruta_interna)) {
            return [
                'tipo' => 'NOMINA_XLSX',
                'periodo_aporte_id' => (int) $importacion->periodo_aporte_id,
                'importacion' => $importacion,
                'ruta_interna' => $importacion->ruta_interna,
                'nombre_descarga' => $this->nombreSeguro($importacion->nombre_original, 'nomina-'.$documentoId.'.xlsx'),
                'mime' => $importacion->mime ?: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ];
        }

        if ($this->comprobantes->existe($documentoId)) {
            $periodoId = $this->periodoDeComprobante($documentoId);
            if ($periodoId === null) {
                return null;
            }

            return [
                'tipo' => 'COMPROBANTE_FINANCIERO',
                'periodo_aporte_id' => $periodoId,
                'ruta_interna' => $this->comprobantes->rutaComprobante($documentoId),
                'nombre_descarga' => $this->nombreSeguro(null, 'comprobante-'.$documentoId.'.json'),
                'mime' => 'application/json',
            ];
        }

        return null;
    }

    private function esDocumentoBaseBloqueado(int $documentoId): bool
    {
        $ruta = (new FuenteBaseAporteSynth)->rutaDocumento($documentoId);

        return Storage::disk('local')->exists($ruta);
    }

    private function periodoDeComprobante(int $documentoId): ?int
    {
        $abono = AbonoAporte::query()->where('documento_id', $documentoId)->value('periodo_aporte_id');
        if ($abono !== null) {
            return (int) $abono;
        }

        $reg = RegularizacionAporte::query()
            ->where('documento_id', $documentoId)
            ->value('periodo_aporte_id');

        return $reg !== null ? (int) $reg : null;
    }

    private function nombreSeguro(?string $original, string $fallback): string
    {
        $base = $original ? basename($original) : $fallback;
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '_', $base) ?? $fallback;

        return $base !== '' ? $base : $fallback;
    }
}