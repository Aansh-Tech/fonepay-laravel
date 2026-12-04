<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Enums;

enum QrType: string
{
    case IntentQr = 'INTENT_QR';
    case StaticQr = 'STATIC_QR';
    case DynamicQr = 'DYNAMIC_QR';
}
