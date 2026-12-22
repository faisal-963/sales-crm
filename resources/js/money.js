/**
 * Money arithmetic in whole cents. JavaScript numbers are floats (0.1 + 0.2 = 0.30000000000000004),
 * so amounts are turned into integer cents first and back into "1250.00" at the end.
 */
export const toCents = (amount) => Math.round(Number(amount || 0) * 100);
export const fromCents = (cents) => (cents / 100).toFixed(2);

/**
 * A percentage of an amount in cents, rounded half up. The percent has two decimals ("12.50"),
 * so it becomes 1250 hundredths of a percent; adding half of the divisor before flooring rounds half up.
 */
function percentOf(cents, percent) {
    const hundredths = Math.round(Number(percent || 0) * 100);
    return Math.floor((cents * hundredths + 5000) / 10000);
}

/**
 * Live preview of a quote's totals, with the same rounding as the server, which has the final say.
 * Returns the same field names as the API's Quote, so <QuoteTotals> can show either of them.
 */
export function quoteTotals(items, discountPercent, taxPercent) {
    const subtotal = items.reduce((sum, item) => sum + lineTotal(item), 0);
    const discount = percentOf(subtotal, discountPercent);
    const net = subtotal - discount;
    const tax = percentOf(net, taxPercent);

    return {
        subtotal: fromCents(subtotal),
        discount_percent: discountPercent || '0',
        discount_amount: fromCents(discount),
        net: fromCents(net),
        tax_percent: taxPercent || '0',
        tax_amount: fromCents(tax),
        total: fromCents(net + tax),
    };
}

/** Quantity × unit price, in cents. */
export const lineTotal = (item) => Number(item.quantity || 0) * toCents(item.unit_price);
