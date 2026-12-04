<?php

namespace App\Services\Aportes;

use App\Models\ComprobanteFinancieroPrivado;
use App\Models\ImportacionDescuento;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Policies\ImportacionDescuentoPolicy;
use App\Policies\PeriodoAportePolicy;
use App\Services\Aportes\AportesAccesoM11;
use App\Support\AportesOperativo;

final class AutorizarDescargaDocumentoAporteService
{
    public function __construct(
        private readonly AportesAccesoM11 $accesoM11,
    ) {}

    public function puedeDescargar(User $user, array $descriptor): bool
    {
        if (! AportesOperativo::disponible()) {
            return false;
        }

        if (! $this->accesoM11->puedeDescargarDocumento($user)) {
            return false;
        }

        $tipo = (string) ($descriptor['tipo'] ?? '');

        if ($tipo === TipoDocumentoAporteDescargable::NOMINA_XLSX) {
            /** @var ImportacionDescuento|null $importacion */
            $importacion = $descriptor['importacion'] ?? null;
            if (! $importacion instanceof ImportacionDescuento) {
                return false;
            }

            if (AportesAccesoM11::pilotoActivo()) {
                $periodo = PeriodoAporte::query()->find($importacion->periodo_aporte_id);

                return $periodo !== null
                    && (new PeriodoAportePolicy)->historialConciliacion($user, $periodo)
                    && (new PeriodoAportePolicy)->view($user, $periodo);
            }

            return (new ImportacionDescuentoPolicy)->view($user, $importacion);
        }

        if (! TipoDocumentoAporteDescargable::esComprobanteFinanciero($tipo)) {
            return false;
        }

        /** @var ComprobanteFinancieroPrivado|null $comprobante */
        $comprobante = $descriptor['comprobante'] ?? null;
        if (! $comprobante instanceof ComprobanteFinancieroPrivado) {
            return false;
        }

        if (! $comprobante->consumido_at) {
            return false;
        }

        $periodo = PeriodoAporte::query()->find($descriptor['periodo_aporte_id'] ?? $comprobante->periodo_aporte_id);
        if (! $periodo) {
            return false;
        }

        return (new PeriodoAportePolicy)->view($user, $periodo);
    }

    /**
     * @param  array<string, mixed>  $descriptor
     */
    public function puedeExponerEnlace(User $user, array $descriptor): bool
    {
        return $this->puedeDescargar($user, $descriptor);
    }
}