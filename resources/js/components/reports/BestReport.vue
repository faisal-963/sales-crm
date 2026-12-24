<script setup>
import { computed } from 'vue';
import { useResource } from '../../composables/useResource';
import { downloadCsv } from '../../csv';
import { money, percent } from '../../format';
import { number, t } from '../../kit/i18n';
import PieceBar from '../../kit/PieceBar.vue';
import { withCurrency } from '../../setup';
import ReportPanel from './ReportPanel.vue';

/** The clients and products that brought in most in the last year. */
const report = useResource(() => '/reports/best');

const lists = computed(() => [
    {
        key: 'clients',
        rows: report.data.clients.map((row) => ({ ...row, note: `${t('deals.count', { n: row.count })}${t('common.comma')}${percent(Math.round((row.value / report.data.total) * 100))}`, to: `/companies/${row.id}` })),
    },
    { key: 'products', rows: report.data.products.map((row) => ({ ...row, note: t('reports.pieces', { n: row.quantity }) })) },
]);
const width = (row, rows) => (row.value / Math.max(rows[0].value, 1)) * 100;

const exportRows = () =>
    downloadCsv(
        t('reports.tabs.best'),
        [t('fields.type'), t('fields.name'), t('fields.quantity'), t('fields.value')],
        [...report.data.clients.map((row) => [t('fields.company'), row.name, row.count, row.value]), ...report.data.products.map((row) => [t('reports.product'), row.name, row.quantity, row.value])],
    );
</script>

<template>
    <ReportPanel :title="withCurrency(t('reports.tabs.best'))" :hint="t('reports.bestHint', { total: money(report.data?.total ?? 0) })" :report="report" :is-empty="report.data?.clients.length === 0" :empty="t('reports.bestEmpty')" @export="exportRows">
        <div class="grid gap-8 lg:grid-cols-2">
            <section v-for="{ key, rows } in lists" :key="key">
                <h3 class="mb-3 font-semibold">{{ t(`reports.${key}`) }}</h3>
                <p v-if="!rows.length" class="text-soft">{{ t('reports.productsEmpty') }}</p>
                <ol class="space-y-3">
                    <li v-for="(row, i) in rows" :key="row.name">
                        <p class="flex justify-between gap-4">
                            <span class="min-w-0">
                                <span class="me-2 text-soft tabular-nums">{{ number(i + 1) }}</span>
                                <RouterLink v-if="row.to" :to="row.to" class="link"><bdi>{{ row.name }}</bdi></RouterLink>
                                <bdi v-else class="font-semibold">{{ row.name }}</bdi>
                                <span class="ms-2 text-sm text-soft">{{ row.note }}</span>
                            </span>
                            <strong class="tabular-nums">{{ money(row.value) }}</strong>
                        </p>
                        <PieceBar class="mt-1 h-3!" :color="key === 'clients' ? 'var(--p)' : 'var(--a)'" :percent="width(row, rows)" aria-hidden="true" />
                    </li>
                </ol>
            </section>
        </div>
    </ReportPanel>
</template>
