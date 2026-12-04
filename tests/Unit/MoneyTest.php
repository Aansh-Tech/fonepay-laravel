<?php

declare(strict_types=1);

namespace Aansh\Fonepay\Tests\Unit;

use Aansh\Fonepay\Enums\PaymentState;
use Aansh\Fonepay\Exceptions\ConfigurationException;
use Aansh\Fonepay\Exceptions\InvalidAmountException;
use Aansh\Fonepay\Support\JsonBody;
use Aansh\Fonepay\Support\Money;
use Aansh\Fonepay\Support\ReferenceLabel;
use Aansh\Fonepay\Tests\TestCase;

class MoneyTest extends TestCase
{
    public function test_it_converts_decimals_to_exact_minor_units(): void
    {
        $money = Money::fromDecimal('1234.56');

        $this->assertSame(123456, $money->minor());
        $this->assertSame('1234.56', $money->toDecimal());
    }

    public function test_it_handles_integers_and_floats_without_float_drift(): void
    {
        $this->assertSame('1000.00', Money::fromDecimal(1000)->toDecimal());
        $this->assertSame('1000.25', Money::fromDecimal(1000.25)->toDecimal());
        $this->assertSame('0.10', Money::fromDecimal(0.1)->toDecimal());
    }

    public function test_it_rejects_precision_beyond_scale(): void
    {
        $this->expectException(InvalidAmountException::class);

        Money::fromDecimal('10.001');
    }

    public function test_it_rejects_non_numeric_amounts(): void
    {
        $this->expectException(InvalidAmountException::class);

        Money::fromDecimal('10,00.00');
    }

    public function test_it_compares_exactly(): void
    {
        $this->assertTrue(Money::fromDecimal('100.00')->equals(Money::fromDecimal('100')));
        $this->assertFalse(Money::fromDecimal('100.00')->equals(Money::fromDecimal('100.01')));
        $this->assertSame(-1, Money::fromDecimal('1.00')->compare(Money::fromDecimal('2.00')));
    }

    public function test_it_serialises_to_a_plain_decimal_string(): void
    {
        $this->assertSame('"10.50"', json_encode(Money::fromDecimal('10.50')));
    }

    public function test_it_encodes_money_as_an_unquoted_number(): void
    {
        $json = JsonBody::encode([
            'amount' => Money::fromDecimal('1000.00'),
            'referenceLabel' => 'REF-1',
        ]);

        $this->assertSame('{"amount":1000.00,"referenceLabel":"REF-1"}', $json);
    }

    public function test_json_body_escapes_strings_safely(): void
    {
        $json = JsonBody::encode(['billId' => 'BILL-"1"']);

        $this->assertSame('{"billId":"BILL-\"1\""}', $json);
    }

    public function test_payment_state_maps_gateway_statuses(): void
    {
        $map = require __DIR__.'/../../config/fonepay.php';

        $this->assertSame(PaymentState::Completed, PaymentState::fromGateway('completed', $map['states']));
        $this->assertSame(PaymentState::Pending, PaymentState::fromGateway(' IN_PROGRESS ', $map['states']));
        $this->assertSame(PaymentState::Failed, PaymentState::fromGateway('EXPIRED', $map['states']));
        $this->assertSame(PaymentState::Cancelled, PaymentState::fromGateway('reversed', $map['states']));
        $this->assertSame(PaymentState::Unknown, PaymentState::fromGateway('BRAND_NEW', $map['states']));
        $this->assertSame(PaymentState::Unknown, PaymentState::fromGateway(null, $map['states']));
    }

    public function test_reference_labels_are_unique_and_validated(): void
    {
        $first = ReferenceLabel::make('FEE');
        $second = ReferenceLabel::make('FEE');

        $this->assertNotSame($first->value(), $second->value());
        $this->assertStringStartsWith('FEE-', $first->value());
    }

    public function test_reference_labels_reject_bad_characters(): void
    {
        $this->expectException(ConfigurationException::class);

        ReferenceLabel::fromString('REF 001');
    }
}
