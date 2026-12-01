<?php

namespace App\Services\Finanzas;

use Illuminate\Support\Facades\Storage;

final class ComprobantePrivadoService
{
    public function rutaComprobante(int $documentoId): string
    {
        return 'private/finanzas/comprobantes/'.$documentoId.'.json';
    }

    public function existe(int $documentoId): bool
    {
        return Storage::disk('local')->exists($this->rutaComprobante($documentoId));
    }

    public function validarPresente(int $documentoId): void
    {
        if (! $this->existe($documentoId)) {
            throw new \DomainException('Comprobante privado no encontrado.');
        }
    }
}