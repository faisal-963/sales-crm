<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /** Includes every spelling the "decimal:0,2" validation rule lets through. */
    public static function amounts(): array
    {
        return [
            'two decimals' => ['12.50', 1250],
            'one decimal' => ['12.5', 1250],
            'whole number' => ['12', 1200],
            'integer' => [12, 1200],
            'float' => [0.29, 29],
            'zero' => ['0', 0],
            'no leading zero' => ['.5', 50],
            'trailing dot' => ['5.', 500],
            'plus sign' => ['+5', 500],
            'minus zero' => ['-0', 0],
        ];
    }

    #[Test]
    #[DataProvider('amounts')]
    public function it_converts_an_amount_to_cents(string|int|float $amount, int $cents): void
    {
        $this->assertSame($cents, Money::toMinor($amount));
    }

    public static function invalidAmounts(): array
    {
        return [['-1'], ['-0.01'], ['1.234'], ['1,50'], ['abc'], [''], ['.'], ['+'], ['1e3']];
    }

    #[Test]
    #[DataProvider('invalidAmounts')]
    public function it_refuses_anything_that_is_not_a_plain_amount(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::toMinor($amount);
    }

    #[Test]
    public function it_formats_cents_with_two_decimals(): void
    {
        $this->assertSame('1250.00', Money::format(125_000));
        $this->assertSame('0.05', Money::format(5));
        $this->assertSame('-0.05', Money::format(-5));
    }
}
