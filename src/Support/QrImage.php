<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Support;

use Aansh\Fonepay\Data\QrCode;
use Aansh\Fonepay\Exceptions\ConfigurationException;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Optional helper for turning a QR string into an SVG data URI. Requires
 * bacon/bacon-qr-code, which is a suggested dependency only.
 */
final class QrImage
{
    /**
     * @return string SVG data URI
     */
    public static function svgDataUri(QrCode|string $qr, int $size = 320): string
    {
        if (! class_exists(Writer::class)) {
            throw new ConfigurationException('QrImage requires the [bacon/bacon-qr-code] package.');
        }

        $content = $qr instanceof QrCode ? $qr->qrString : $qr;

        $writer = new Writer(new ImageRenderer(
            new RendererStyle($size, 1),
            new SvgImageBackEnd,
        ));

        $svg = $writer->writeString($content);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
