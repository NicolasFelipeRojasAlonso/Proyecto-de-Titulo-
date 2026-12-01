<?php

namespace App\Services\Aportes;

use App\Models\ImportacionDescuento;
use App\Models\User;
use App\Policies\ImportacionDescuentoPolicy;
use App\Support\AportesOperativo;

final class AutorizarDescargaDocumentoAporteService
{
    public function puedeDescargar(User $user, array $descriptor): bool
    {
        if (! AportesOperativo::disponible()) {
            return false;
        }

        // PENDIENTE_M11: permiso atómico aportes.documento.descargar por tipo.

        if (($descriptor['tipo'] ?? '') !== TipoDocumentoAporteDescargable::NOMINA_XLSX) {
            return false;
        }

        /** @var ImportacionDescuento|null $importacion */
        $importacion = $descriptor['importacion'] ?? null;
        if (! $importacion instanceof ImportacionDescuento) {
            return false;
        }

        return (new ImportacionDescuentoPolicy)->view($user, $importacion);
    }

    /**
     * @param  array<string, mixed>  $descriptor
     */
    public function puedeExponerEnlace(User $user, array $descriptor): bool
    {
        return $this->puedeDescargar($user, $descriptor);
    }
}