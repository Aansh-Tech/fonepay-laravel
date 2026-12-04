<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Enums;

enum PaymentMode: string
{
    case Qr = 'QR';
    case Intent = 'INTENT';
    case IntentQr = 'INTENT_QR';
}
