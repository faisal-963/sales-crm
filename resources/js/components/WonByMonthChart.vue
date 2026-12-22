<script setup>
import { computed } from 'vue';
import { money, month, shortMoney } from '../format';
import { t } from '../kit/i18n';

/**
 * Won value per month: six bars, each cut at its value, with the rest hatched up to the best month.
 * `months` = [{ month: "2026-12", count, value }], oldest first.
 */
const props = defineProps({ months: { type: Array, required: true } });

const largest = computed(() => Math.max(...props.months.map((m) => Number(m.value)), 1)); // at least 1: no division by zero
const height = (m) => (Number(m.value) / largest.value) * 100;
</script>

<template>
    <figure class="relative">
        <!-- The columns are a drawing: screen readers get the table below instead. -->
        <div class="flex gap-2 sm:gap-4" aria-hidden="true">
            <div v-for="m in months" :key="m.month" class="min-w-0 flex-1 text-center" :title="`${month(m.month)}: ${money(m.value)} · ${t('deals.count', { n: m.count })}`">
                <p class="truncate text-sm font-semibold tabular-nums" :class="Number(m.value) ? '' : 'text-soft'">{{ shortMoney(m.value) }}</p>
                <div class="mt-1 flex h-44 flex-col gap-1">
                    <span v-if="height(m) < 100" class="hatch flex-1"></span>
                    <span v-if="height(m) > 0" class="cut-up min-h-1 bg-piece" :style="{ height: `${height(m)}%` }"></span>
                </div>
                <p class="mt-1 truncate text-sm text-soft">{{ month(m.month, false) }}</p>
            </div>
        </div>
        <table class="sr-only">
            <caption>{{ t('home.byMonth') }}</caption>
            <thead><tr><th>{{ t('home.month') }}</th><th>{{ t('home.dealsWon') }}</th><th>{{ t('fields.value') }}</th></tr></thead>
            <tbody>
                <tr v-for="m in months" :key="m.month"><td>{{ month(m.month) }}</td><td>{{ m.count }}</td><td>{{ money(m.value) }}</td></tr>
            </tbody>
        </table>
    </figure>
</template>
