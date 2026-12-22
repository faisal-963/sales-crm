<script setup>
import { computed } from 'vue';
import { auth } from '../auth';
import { isolate, money, percent } from '../format';
import { t } from '../kit/i18n';
import { withCurrency } from '../setup';
import PieceStats from '../kit/PieceStats.vue';
import { useResource } from '../composables/useResource';
import ActivityList from '../components/ActivityList.vue';
import EmptyState from '../components/EmptyState.vue';
import FunnelChart from '../components/FunnelChart.vue';
import Hint from '../components/Hint.vue';
import LoadError from '../components/LoadError.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import Skeleton from '../components/Skeleton.vue';
import WonByMonthChart from '../components/WonByMonthChart.vue';

const report = useResource(() => '/reports/dashboard');
const overdue = useResource(() => '/activities?status=overdue');
const today = useResource(() => '/activities?status=today');

const SHOWN = 6; // per list; the rest is one click away on the Follow-ups page
const followUps = computed(() => [
    { key: 'overdue', title: t('home.overdueList'), list: overdue, empty: t('home.noOverdue') },
    { key: 'today', title: t('home.todayList'), list: today, empty: t('home.noToday') },
]);

function reload() {
    report.load();
    overdue.load();
    today.load();
}

const greeting = computed(() => {
    const hour = new Date().getHours();
    const part = hour < 12 ? 'morning' : hour < 18 ? 'afternoon' : 'evening';
    return t(`home.${part}`, { name: isolate(auth.user.name.split(' ')[0]) });
});

const firstLine = computed(() => {
    const n = report.data?.overdue_activities;
    if (n == null) return ' '; // keeps the line's height while loading
    return n ? t('home.overdue', { n }) : t('home.clear');
});

// While loading there are no values yet; PieceStats then shows "…" instead of zeros. Each figure leads to the list behind it.
const stats = computed(() => {
    const r = report.data;
    const list = [
        { label: withCurrency(t('home.openValue')), value: r && money(r.open_value), note: r && t('home.openNote', { deals: t('deals.count', { n: r.open_deals }), weighted: money(r.weighted_value) }), to: '/pipeline' },
        { label: withCurrency(t('home.wonMonth')), value: r && money(r.won_this_month.value), note: r && t('deals.count', { n: r.won_this_month.count }), to: '/pipeline?stage=won' },
        { label: t('home.winRate'), value: r && (r.win_rate === null ? '—' : percent(r.win_rate)), note: r?.win_rate === null ? t('home.noClosed') : t('home.last90'), to: auth.leadsTeam ? '/team' : undefined },
        { label: t('home.overdueStat'), value: r?.overdue_activities, note: t('home.overdueNote'), to: '/activities?tab=overdue', danger: r?.overdue_activities > 0 },
    ];
    // Reps cannot approve quotes, so the figure would always be empty for them.
    if (auth.leadsTeam) list.push({ label: t('home.awaiting'), value: r?.quotes_awaiting_me, note: t('home.awaitingNote'), to: '/quotes?tab=awaiting' });
    return list;
});
</script>

<template>
    <PageHeader :title="greeting" :subtitle="firstLine">
        <div class="flex flex-wrap gap-2">
            <RouterLink to="/activities?new=1" class="btn-secondary">{{ t('activities.new') }}</RouterLink>
            <RouterLink to="/pipeline?new=1" class="btn">{{ t('deals.new') }}</RouterLink>
        </div>
    </PageHeader>
    <!-- A keyboard shortcut is no help on a phone; there the finder is in the menu. -->
    <Hint id="flow">{{ t('home.flow') }}</Hint>
    <div class="hidden lg:block"><Hint id="finder">{{ t('home.hint') }}</Hint></div>

    <LoadError v-if="report.error" :error="report.error" what="numbers" @retry="report.load" />
    <template v-else>
        <PieceStats :stats="stats" />
        <div class="mt-4 grid gap-1 lg:grid-cols-2">
            <Panel :title="t('home.funnel')">
                <FunnelChart v-if="report.data" :stages="report.data.funnel" />
                <div v-else class="space-y-4"><Skeleton v-for="bar in 4" :key="bar" class="h-10 w-full" /></div>
            </Panel>
            <Panel :title="t('home.byMonth')">
                <WonByMonthChart v-if="report.data" :months="report.data.won_by_month" />
                <Skeleton v-else class="h-54 w-full" />
            </Panel>
        </div>
    </template>

    <div class="mt-4 grid gap-1 lg:grid-cols-2">
        <Panel v-for="{ key, title, list, empty } in followUps" :key="key" :title="title">
            <template #actions>
                <RouterLink :to="`/activities?tab=${key}`" class="link">{{ t('home.seeAll') }}</RouterLink>
            </template>
            <LoadError v-if="list.error" :error="list.error" what="activities" @retry="list.load" />
            <div v-else-if="!list.data" class="space-y-3"><Skeleton v-for="row in 3" :key="row" class="h-11 w-full" /></div>
            <EmptyState v-else-if="!list.data.length" :title="empty" />
            <ActivityList v-else :activities="list.data.slice(0, SHOWN)" quick @changed="reload" />
        </Panel>
    </div>
</template>
