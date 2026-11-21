<?php

namespace Tests\Unit;

use App\Services\Reembolso\DocumentoRequisitoService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DocumentoRequisitoServiceTest extends TestCase
{
    #[Test]
    public function detecta_documentos_faltantes(): void
    {
        $service = new DocumentoRequisitoService;
        $faltantes = $service->faltantes('examenes', [
            ['tipo_requisito' => 'Orden médica'],
        ]);
        $this->assertSame(['Boleta'], $faltantes);
    }

    #[Test]
    public function documentacion_completa_es_valida(): void
    {
        $service = new DocumentoRequisitoService;
        $faltantes = $service->faltantes('examenes', [
            ['tipo_requisito' => 'Orden médica'],
            ['tipo_requisito' => 'Boleta'],
        ]);
        $this->assertSame([], $faltantes);
    }
}