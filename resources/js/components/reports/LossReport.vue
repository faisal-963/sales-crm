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

/** Why deals were lost in the last year, and how far they had come. */
const report = useResource(() => '/reports/losses');

const share = (count) => (count / report.data.total.count) * 100;
const mostStage = computed(() => Math.max(...report.data.stages.map((stage) => stage.count), 1));

const exportRows = () =>
    downloadCsv(t('reports.tabs.losses'), [t('reports.reason'), t('deals.title'), t('fields.value')], report.data.reasons.map((row) => [row.reason, row.count, row.value]));
</script>

<template>
    <ReportPanel :title="t('reports.tabs.losses')" :hint="t('reports.lossesHint')" :report="report" :is-empty="report.data?.total.count === 0" :empty="t('reports.lossesEmpty')" @export="exportRows">
        <p class="mb-5 text-lg">
            {{ t('reports.lossesSum', { deals: t('deals.count', { n: report.data.total.count }), value: money(report.data.total.value), won: t('deals.count', { n: report.data.won_count }) }) }}
        </p>
        <div class="grid gap-8 lg:grid-cols-[3fr_2fr]">
            <section>
                <h3 class="mb-3 font-semibold">{{ t('reports.reason') }}</h3>
                <ol class="space-y-3">
                    <li v-for="row in report.data.reasons" :key="row.reason">
                        <p class="flex flex-wrap justify-between gap-x-4">
                            <span class="font-semibold"><bdi>{{ row.reason || t('reports.noReason') }}</bdi></span>
                            <span class="text-soft tabular-nums">{{ t('deals.count', { n: row.count }) }} · {{ money(row.value) }}</span>
                        </p>
                        <PieceBar class="mt-1" :percent="share(row.count)" aria-hidden="true" />
                    </li>
                </ol>
            </section>
            <section>
                <h3 class="mb-3 font-semibold">{{ t('reports.lostIn') }}</h3>
                <ol class="space-y-3">
                    <li v-for="stage in report.data.stages" :key="stage.key">
                        <p class="flex justify-between gap-4"><span>{{ label('stages', stage.key) }}</span><strong class="tabular-nums">{{ stage.count }}</strong></p>
                        <PieceBar class="mt-1 h-3!" color="var(--c)" :percent="(stage.count / mostStage) * 100" aria-hidden="true" />
                    </li>
                </ol>
            </section>
        </div>
        <p class="mt-6 text-sm text-soft">{{ withCurrency(t('fields.value')) }}</p>
    </ReportPanel>
</template>
