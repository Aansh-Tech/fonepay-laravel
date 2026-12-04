<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Events;

use Aansh\Fonepay\Data\Receipt;

final readonly class PaymentVerified
{
    public function __construct(
        public Receipt $receipt,
        public string $connection,
    ) {}
}
