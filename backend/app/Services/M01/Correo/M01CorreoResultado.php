<?php

namespace App\Services\M01\Correo;

final readonly class M01CorreoResultado
{
    public const ACEPTADA = 'ACEPTADA';

    public const RECHAZO = 'RECHAZO';

    public const INCIERTA = 'INCIERTA';

    public function __construct(
        public string $codigo,
        public ?string $proveedorMensajeId = null,
        public ?string $detalle = null,
    ) {}
}