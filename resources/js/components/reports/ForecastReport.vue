<script setup>
import { computed } from 'vue';
import { useResource } from '../../composables/useResource';
import { downloadCsv } from '../../csv';
import { money, month, shortMoney } from '../../format';
import { t } from '../../kit/i18n';
import PieceStats from '../../kit/PieceStats.vue';
import { withCurrency } from '../../setup';
import ReportPanel from './ReportPanel.vue';

/** What the open deals should bring in. The solid part of a column is the value times the chance to win. */
const report = useResource(() => '/reports/forecast');

const columns = computed(() => {
    const { late, months, later } = report.data;
    return [
        ...(late.count ? [{ ...late, name: t('reports.late'), late: true }] : []),
        ...months.map((row) => ({ ...row, name: month(row.month, false) })),
        ...(later.count ? [{ ...later, name: t('reports.later') }] : []),
    ];
});
const largest = computed(() => Math.max(...columns.value.map((column) => Number(column.value)), 1)); // at least 1: no division by zero
const height = (value) => ({ height: `${(Number(value) / largest.value) * 100}%` });

const stats = computed(() => {
    const { this_month: now, months } = report.data;
    const expected = Number(now.won) + Number(months[0].weighted);
    return [
        { label: t('reports.expected'), value: money(expected), note: t('reports.expectedNote') },
        { label: t('home.wonMonth'), value: money(now.won), note: now.target ? t('targets.of', { target: money(now.target) }) : t('targets.none'), to: '/targets' },
        ...(now.target ? [{ label: t('reports.gap'), value: money(Math.max(Number(now.target) - expected, 0)), note: t('reports.gapNote') }] : []),
    ];
});

const exportRows = () =>
    downloadCsv(
        t('reports.tabs.forecast'),
        [t('home.month'), t('deals.title'), t('fields.value'), t('deals.weighted')],
        columns.value.map((column) => [column.month ?? column.name, column.count, column.value, column.weighted]),
    );
</script>

<template>
    <ReportPanel :title="withCurrency(t('reports.tabs.forecast'))" :hint="t('reports.forecastHint')" :report="report" @export="exportRows">
        <PieceStats :stats="stats" class="mb-6 [&>.bg-panel]:bg-paper" />
        <div class="flex gap-2 overflow-x-auto sm:gap-4">
            <div v-for="column in columns" :key="column.name" class="min-w-14 flex-1 text-center">
                <p class="text-sm font-semibold tabular-nums" :title="money(column.weighted)">{{ shortMoney(column.weighted) }}</p>
                <div class="mt-1 flex h-48 items-end border-b border-line" aria-hidden="true">
                    <div class="relative w-full" :class="column.late ? 'bg-warn/25' : 'bg-piece/25'" :style="height(column.value)">
                        <div class="absolute inset-x-0 bottom-0" :class="column.late ? 'bg-warn' : 'bg-piece'" :style="{ height: Number(column.value) ? `${(column.weighted / column.value) * 100}%` : 0 }"></div>
                    </div>
                </div>
                <p class="mt-1 font-semibold" :class="column.late ? 'text-warn' : ''">{{ column.name }}</p>
                <p class="text-sm text-soft">{{ t('deals.count', { n: column.count }) }}</p>
                <p class="text-sm text-soft tabular-nums">{{ shortMoney(column.value) }}</p>
            </div>
        </div>
        <p v-if="report.data.late.count" class="notice mt-4">{{ t('reports.lateNote', { deals: t('deals.count', { n: report.data.late.count }) }) }}</p>
        <p v-if="report.data.undated.count" class="notice mt-4">{{ t('reports.undatedNote', { deals: t('deals.count', { n: report.data.undated.count }), value: money(report.data.undated.value) }) }}</p>
    </ReportPanel>
</template>
