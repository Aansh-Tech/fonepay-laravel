<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Events;

use Aansh\Fonepay\Data\GenerateQrRequest;
use Aansh\Fonepay\Data\QrCode;

final readonly class QrGenerated
{
    public function __construct(
        public GenerateQrRequest $request,
        public QrCode $qr,
        public string $connection,
    ) {}
}
