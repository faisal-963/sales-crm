<?php

namespace App\Services\Quotes;

/**
 * Quote totals in integer cents. Percentages are basis points (12.50% = 1250), so no
 * floating point is involved and the PDF, the API and the database always agree.
 */
final class QuoteCalculator
{
    /**
     * @param  list<array{quantity: int, unit_price: int}>  $items
     * @return array{subtotal: int, discount_amount: int, net: int, tax_amount: int, total: int}
     */
    public static function totals(array $items, int $discountBp, int $taxBp): array
    {
        $subtotal = array_sum(array_map(fn (array $item) => $item['quantity'] * $item['unit_price'], $items));
        $discount = self::percentage($subtotal, $discountBp);
        $net = $subtotal - $discount;
        $tax = self::percentage($net, $taxBp);

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'net' => $net,
            'tax_amount' => $tax,
            'total' => $net + $tax,
        ];
    }

    /** Rounds half a cent up. */
    private static function percentage(int $amount, int $basisPoints): int
    {
        return intdiv($amount * $basisPoints + 5000, 10000);
    }
}
