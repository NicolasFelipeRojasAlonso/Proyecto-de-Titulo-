<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;

final class ComprobanteFinancieroPdfFactory
{
    public static function contenidoPdf(): string
    {
        return "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    }

    public static function archivo(string $nombre = 'comprobante-demo.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, self::contenidoPdf());
    }
}