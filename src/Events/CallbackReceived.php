<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Events;

use Aansh\Fonepay\Data\CallbackPayload;

final readonly class CallbackReceived
{
    public function __construct(
        public CallbackPayload $payload,
        public string $connection,
    ) {}
}
