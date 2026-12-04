<?php

namespace App\Services\M15\Correo;

final readonly class M15CorreoResultado
{
    public const ACEPTADA = 'ACEPTADA_PROVEEDOR';

    public const RECHAZO = 'RECHAZO_PROVEEDOR';

    public const INCIERTA = 'INCIERTA';

    public function __construct(
        public string $codigo,
        public ?string $proveedorMensajeId = null,
        public ?string $detalle = null,
    ) {}
}