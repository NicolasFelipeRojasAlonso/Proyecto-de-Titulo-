<?php

namespace App\Services\Reembolso;

class DocumentoRequisitoService
{
    /**
     * @param  list<array{tipo_requisito: string}>  $documentos
     * @return list<string> faltantes
     */
    public function faltantes(string $tipoPrestacion, array $documentos): array
    {
        $requeridos = ReglasReembolso::documentosRequeridos($tipoPrestacion);
        $presentes = collect($documentos)->pluck('tipo_requisito')->map(fn ($v) => mb_strtolower(trim($v)))->all();

        $faltantes = [];
        foreach ($requeridos as $req) {
            $needle = mb_strtolower($req);
            $ok = false;
            foreach ($presentes as $p) {
                if ($p === $needle || str_contains($p, $needle) || str_contains($needle, $p)) {
                    $ok = true;
                    break;
                }
            }
            if (! $ok) {
                $faltantes[] = $req;
            }
        }

        return $faltantes;
    }
}