<?php

namespace App\Services\Reembolso;

final class M04VersionExpedienteConflictoException extends \DomainException
{
    public function __construct(
        public readonly string $codigo,
        string $message,
        public readonly int $revisionActual,
    ) {
        parent::__construct($message);
    }
}