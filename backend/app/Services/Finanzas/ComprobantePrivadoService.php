<?php

namespace App\Services\Finanzas;

use App\Models\ComprobanteFinancieroPrivado;
use Illuminate\Support\Facades\Storage;

final class ComprobantePrivadoService
{
    public function rutaComprobante(int $documentoId): string
    {
        return 'private/finanzas/comprobantes/'.$documentoId.'.json';
    }

    public function existe(int $documentoId): bool
    {
        if (Storage::disk('local')->exists($this->rutaComprobante($documentoId))) {
            return true;
        }

        $registro = ComprobanteFinancieroPrivado::query()->find($documentoId);

        return $registro !== null
            && Storage::disk('local')->exists($registro->ruta_interna);
    }

    public function validarPresente(int $documentoId): void
    {
        if (! $this->existe($documentoId)) {
            throw new \DomainException('Comprobante privado no encontrado.');
        }
    }
}