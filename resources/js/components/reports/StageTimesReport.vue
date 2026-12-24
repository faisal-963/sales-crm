<script setup>
import { computed } from 'vue';
import { useResource } from '../../composables/useResource';
import { downloadCsv } from '../../csv';
import { money } from '../../format';
import { t } from '../../kit/i18n';
import PieceBar from '../../kit/PieceBar.vue';
import { label } from '../../labels';
import { withCurrency } from '../../setup';
import ReportPanel from './ReportPanel.vue';

/** How long a deal usually stays in each stage, and the open ones that are taking longer. */
const report = useResource(() => '/reports/stage-times');

const longest = computed(() => Math.max(...report.data.stages.map((stage) => stage.average_days ?? 0), 1));
const days = (n) => t('reports.days', { n: Math.round(n) });
const total = computed(() => report.data.stages.reduce((sum, stage) => sum + (stage.average_days ?? 0), 0));

const exportRows = () =>
    downloadCsv(
        t('reports.slow'),
        [t('fields.deal'), t('fields.company'), t('fields.stage'), t('reports.inStage'), t('fields.value')],
        report.data.slow.map((deal) => [deal.title, deal.company, label('stages', deal.stage), deal.days, deal.value]),
    );
</script>

<template>
    <ReportPanel :title="t('reports.tabs.stages')" :hint="t('reports.stagesHint')" :report="report" @export="exportRows">
        <ol class="space-y-3">
            <li v-for="stage in report.data.stages" :key="stage.key" class="grid grid-cols-[1fr_auto] items-center gap-x-4 sm:grid-cols-[9rem_1fr_7rem]">
                <span class="font-semibold">{{ label('stages', stage.key) }}<span class="block text-sm font-normal text-soft">{{ t('deals.count', { n: stage.open_deals }) }}</span></span>
                <PieceBar class="order-last col-span-full sm:order-none sm:col-span-1" :percent="((stage.average_days ?? 0) / longest) * 100" aria-hidden="true" />
                <span class="text-end">{{ stage.average_days === null ? '—' : days(stage.average_days) }}</span>
            </li>
        </ol>
        <p class="mt-3 font-semibold">{{ t('reports.wholeWay', { days: days(total) }) }}</p>

        <h3 class="mt-8 mb-2 font-semibold">{{ t('reports.slow') }}</h3>
        <p v-if="!report.data.slow.length" class="text-soft">{{ t('reports.slowEmpty') }}</p>
        <div v-else class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>{{ t('fields.deal') }}</th>
                        <th>{{ t('fields.stage') }}</th>
                        <th class="num">{{ t('reports.inStage') }}</th>
                        <th class="num">{{ withCurrency(t('fields.value')) }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="deal in report.data.slow" :key="deal.id">
                        <td>
                            <RouterLink :to="`/deals/${deal.id}`" class="link"><bdi>{{ deal.title }}</bdi></RouterLink>
                            <span class="block text-sm text-soft"><bdi>{{ deal.company }}</bdi></span>
                        </td>
                        <td>{{ label('stages', deal.stage) }}</td>
                        <td class="num font-semibold text-warn">{{ days(deal.days) }}</td>
                        <td class="num">{{ money(deal.value) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </ReportPanel>
</template>
