<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Exceptions;

use RuntimeException;
use Throwable;

class FonepayException extends RuntimeException
{
    public function __construct(
        string $message,
        int $code = 0,
        ?Throwable $previous = null,
        private readonly ?string $errorCode = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function errorCode(): ?string
    {
        return $this->errorCode;
    }
}
