<script setup>
import { money, percent } from '../format';
import { t } from '../kit/i18n';
import PieceBar from '../kit/PieceBar.vue';
import { useResource } from '../composables/useResource';
import EmptyState from '../components/EmptyState.vue';
import LoadError from '../components/LoadError.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import Skeleton from '../components/Skeleton.vue';

const report = useResource(() => '/reports/team');
</script>

<template>
    <PageHeader :title="t('nav.team')" :subtitle="t('team.subtitle')" />

    <Panel>
        <LoadError v-if="report.error" :error="report.error" what="report" @retry="report.load" />
        <EmptyState v-else-if="report.data && !report.data.length" :title="t('team.empty')" />
        <div v-else class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>{{ t('team.person') }}</th>
                        <th class="num">{{ t('team.openDeals') }}</th>
                        <th class="num">{{ t('team.openValue') }}</th>
                        <th class="num">{{ t('team.won') }}</th>
                        <th class="num">{{ t('team.wonValue') }}</th>
                        <th class="num">{{ t('team.lost') }}</th>
                        <th>{{ t('team.winRate') }}</th>
                        <th class="num">{{ t('team.overdue') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-if="!report.data">
                        <tr v-for="row in 4" :key="row">
                            <td v-for="column in 8" :key="column"><Skeleton class="h-5 w-full min-w-12" /></td>
                        </tr>
                    </template>
                    <tr v-for="row in report.data" v-else :key="row.user.id">
                        <td class="font-semibold"><bdi>{{ row.user.name }}</bdi></td>
                        <td class="num">{{ row.open_deals }}</td>
                        <td class="num">{{ money(row.open_value) }}</td>
                        <td class="num">{{ row.won_count }}</td>
                        <td class="num">{{ money(row.won_value) }}</td>
                        <td class="num">{{ row.lost_count }}</td>
                        <td>
                            <!-- No closed deals is not the same as 0%, so it gets no bar at all. -->
                            <span v-if="row.win_rate === null">—</span>
                            <span v-else class="flex items-center gap-2">
                                <PieceBar class="w-28" :percent="Number(row.win_rate)" aria-hidden="true" />
                                <span class="tabular-nums">{{ percent(row.win_rate) }}</span>
                            </span>
                        </td>
                        <td class="num" :class="row.overdue_activities ? 'font-semibold text-danger' : ''">{{ row.overdue_activities }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Panel>
</template>
