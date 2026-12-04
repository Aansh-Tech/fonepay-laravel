<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Tests\Feature;

use Aansh\Fonepay\Data\QrCode;
use Aansh\Fonepay\Support\QrImage;
use Aansh\Fonepay\Tests\TestCase;

class QrImageTest extends TestCase
{
    public function test_it_renders_a_qr_string_as_an_svg_data_uri(): void
    {
        $uri = QrImage::svgDataUri(QrCode::fromArray(['qrString' => '00020101021243650016COM.FONEPAY']));

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);

        $decoded = base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')), true);

        $this->assertNotFalse($decoded);
        $this->assertStringContainsString('<svg', (string) $decoded);
    }

    public function test_it_renders_a_raw_qr_string(): void
    {
        $uri = QrImage::svgDataUri('plain-qr-content', 200);

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);
    }
}
