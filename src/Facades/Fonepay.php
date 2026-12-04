<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Facades;

use Aansh\Fonepay\FonepayManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Aansh\Fonepay\Client\FonepayClient client(?string $connection = null)
 * @method static \Aansh\Fonepay\Client\FonepayClient connection(?string $connection = null)
 * @method static \Aansh\Fonepay\Data\QrCode generateQrCode(\Aansh\Fonepay\Data\GenerateQrRequest $request)
 * @method static \Aansh\Fonepay\Data\QrCode createQr(\Aansh\Fonepay\Data\GenerateQrRequest $request)
 * @method static \Aansh\Fonepay\Data\QrCode generateOrResume(\Aansh\Fonepay\Data\GenerateQrRequest $request)
 * @method static list<\Aansh\Fonepay\Data\Bank> getBanks()
 * @method static \Aansh\Fonepay\Data\PaymentStatus getPaymentStatus(string $referenceLabel)
 * @method static array<string, \Aansh\Fonepay\Data\PaymentStatus|\Throwable> getPaymentStatuses(list<string> $referenceLabels, int $concurrency = 5)
 * @method static \Aansh\Fonepay\Data\Receipt verifyPayment(string $referenceLabel, \Aansh\Fonepay\Support\Money|string|int|float $expectedAmount, ?\Aansh\Fonepay\Data\CallbackPayload $callback = null)
 * @method static \Aansh\Fonepay\Config\ConnectionConfig config()
 * @method static string defaultConnection()
 * @method static list<string> connections()
 * @method static void forget(?string $connection = null)
 *
 * @see FonepayManager
 */
class Fonepay extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'fonepay';
    }
}
