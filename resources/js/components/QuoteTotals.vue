<script setup>
import { money, percent } from '../format';
import { t } from '../kit/i18n';
import { withCurrency } from '../setup';

/** Subtotal → discount → net → tax → total. Takes a Quote from the API, or the live preview made by quoteTotals(). */
defineProps({ totals: { type: Object, required: true } });
</script>

<template>
    <dl class="ms-auto w-full max-w-xs tabular-nums">
        <div class="row"><dt>{{ t('quotes.subtotal') }}</dt><dd>{{ money(totals.subtotal) }}</dd></div>
        <div class="row">
            <dt>{{ t('quotes.discountOf', { percent: percent(totals.discount_percent) }) }}</dt>
            <dd dir="ltr">−{{ money(totals.discount_amount) }}</dd>
        </div>
        <div class="row border-t border-line"><dt>{{ t('quotes.net') }}</dt><dd>{{ money(totals.net) }}</dd></div>
        <div class="row">
            <dt>{{ t('quotes.taxOf', { percent: percent(totals.tax_percent) }) }}</dt>
            <dd>{{ money(totals.tax_amount) }}</dd>
        </div>
        <div class="row mt-1 bg-piece py-2! text-lg font-bold text-on-piece"><dt>{{ withCurrency(t('quotes.total')) }}</dt><dd>{{ money(totals.total) }}</dd></div>
    </dl>
</template>

<style scoped>
.row { display: flex; justify-content: space-between; gap: 1rem; padding: .25rem .75rem; }
</style>
