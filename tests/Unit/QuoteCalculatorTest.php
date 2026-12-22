<?php

namespace Tests\Unit;

use App\Services\Quotes\QuoteCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Amounts are cents and percentages basis points. Every expected figure was worked out by hand. */
class QuoteCalculatorTest extends TestCase
{
    /** items as [quantity, unit price], discount, tax => subtotal, discount, net, tax, total */
    public static function quotes(): array
    {
        return [
            'no discount, no tax' => [[[2, 10_000]], 0, 0, [20_000, 0, 20_000, 0, 20_000]],
            'several lines are added up' => [[[2, 10_000], [3, 333], [1, 1]], 0, 0, [21_000, 0, 21_000, 0, 21_000]],
            'tax is charged on the net, after the discount' => [[[1, 10_000]], 1000, 500, [10_000, 1000, 9000, 450, 9450]],
            'exactly half a cent of discount rounds up' => [[[1, 10]], 500, 0, [10, 1, 9, 0, 9]],
            'just under half a cent rounds down' => [[[1, 10]], 499, 0, [10, 0, 10, 0, 10]],
            'exactly half a cent of tax rounds up' => [[[1, 10]], 0, 500, [10, 0, 10, 1, 11]],
            // 12.5% of 333.33 is 41.66625; 11% of 291.66 is 32.0826
            'both are rounded separately' => [[[1, 33_333]], 1250, 1100, [33_333, 4167, 29_166, 3208, 32_374]],
            // Rounding each of the three lines would give 3 cents instead of 2.
            'the discount is taken from the sum, not per line' => [[[1, 10], [1, 10], [1, 10]], 500, 0, [30, 2, 28, 0, 28]],
            '100% discount leaves nothing to tax' => [[[1, 12_345]], 10_000, 2000, [12_345, 12_345, 0, 0, 0]],
            '100% tax doubles the net' => [[[1, 12_345]], 0, 10_000, [12_345, 0, 12_345, 12_345, 24_690]],
            'free items' => [[[5, 0]], 1000, 1000, [0, 0, 0, 0, 0]],
            // The most the API accepts: 100 lines of 10,000 × 1,000,000.00.
            'the largest possible quote stays exact' => [
                array_fill(0, 100, [10_000, 100_000_000]), 3333, 10_000,
                [100_000_000_000_000, 33_330_000_000_000, 66_670_000_000_000, 66_670_000_000_000, 133_340_000_000_000],
            ],
            // 0.01% of 99,999,999,999,999 is 9,999,999,999.9999
            'large odd amounts do not lose cents' => [
                [[1, 99_999_999_999_999]], 1, 0,
                [99_999_999_999_999, 10_000_000_000, 99_989_999_999_999, 0, 99_989_999_999_999],
            ],
        ];
    }

    #[Test]
    #[DataProvider('quotes')]
    public function it_calculates_the_totals(array $items, int $discount, int $tax, array $expected): void
    {
        $items = array_map(fn (array $item) => ['quantity' => $item[0], 'unit_price' => $item[1]], $items);

        $this->assertSame(
            array_combine(['subtotal', 'discount_amount', 'net', 'tax_amount', 'total'], $expected),
            QuoteCalculator::totals($items, $discount, $tax),
        );
    }
}
