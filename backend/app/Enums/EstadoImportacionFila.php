<?php

namespace App\Enums;

enum EstadoImportacionFila: string
{
    case Valida = 'VALIDA';
    case Excluida = 'EXCLUIDA';
    case Error = 'ERROR';
}