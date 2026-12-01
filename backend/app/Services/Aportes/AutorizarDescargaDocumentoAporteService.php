<?php

namespace App\Services\Aportes;

use App\Models\ImportacionDescuento;
use App\Models\PeriodoAporte;
use App\Models\User;
use App\Policies\ImportacionDescuentoPolicy;
use App\Policies\PeriodoAportePolicy;
use App\Support\AportesOperativo;

final class AutorizarDescargaDocumentoAporteService
{
    public function puedeDescargar(User $user, array $descriptor): bool
    {
        if (! AportesOperativo::disponible()) {
            return false;
        }

        // PENDIENTE_M11: permiso atómico aportes.documento.descargar por tipo.

        if (($descriptor['tipo'] ?? '') === 'NOMINA_XLSX') {
            /** @var ImportacionDescuento|null $importacion */
            $importacion = $descriptor['importacion'] ?? null;
            if (! $importacion instanceof ImportacionDescuento) {
                return false;
            }

            return (new ImportacionDescuentoPolicy)->view($user, $importacion);
        }

        if (($descriptor['tipo'] ?? '') === 'COMPROBANTE_FINANCIERO') {
            if (! $user->esDirectorio()) {
                return false;
            }
            $periodo = PeriodoAporte::query()->find($descriptor['periodo_aporte_id'] ?? 0);
            if (! $periodo) {
                return false;
            }

            return (new PeriodoAportePolicy)->view($user, $periodo);
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $descriptor
     */
    public function puedeExponerEnlace(User $user, array $descriptor): bool
    {
        return $this->puedeDescargar($user, $descriptor);
    }
}