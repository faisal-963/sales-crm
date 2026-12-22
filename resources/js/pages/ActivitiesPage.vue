<script setup>
import { computed, ref } from 'vue';
import { activityCounts } from '../activityCounts';
import { t } from '../kit/i18n';
import { codes, label } from '../labels';
import { useList } from '../composables/useList';
import { useNewForm } from '../composables/useNewForm';
import ActivityFormModal from '../components/ActivityFormModal.vue';
import ActivityList from '../components/ActivityList.vue';
import EmptyState from '../components/EmptyState.vue';
import LoadError from '../components/LoadError.vue';
import PageHeader from '../components/PageHeader.vue';
import Pagination from '../components/Pagination.vue';
import Panel from '../components/Panel.vue';
import Skeleton from '../components/Skeleton.vue';
import Tabs from '../components/Tabs.vue';

const props = defineProps({ tab: String }); // from the URL (?tab=today), see router.js

const type = ref('');
const list = useList('/activities', () => ({ status: props.tab, type: type.value }));
const adding = useNewForm();

// The API counts open follow-ups only; for "done" we know the total once that tab is open.
const tabs = computed(() =>
    [
        { key: 'overdue', label: t('activities.overdue'), count: activityCounts.overdue, urgent: true },
        { key: 'today', label: t('activities.today'), count: activityCounts.today },
        { key: 'upcoming', label: t('activities.upcoming'), count: activityCounts.upcoming },
        { key: 'done', label: t('activities.done'), count: props.tab === 'done' && !type.value && !list.loading ? list.meta?.total : null },
    ].map((tab) => ({ ...tab, to: { path: '/activities', query: { tab: tab.key } } })),
);

const emptyTitle = computed(() => {
    if (type.value) return t('empty.filtered');
    return { overdue: t('activities.noneOverdue'), today: t('activities.noneToday'), upcoming: t('activities.noneUpcoming'), done: t('activities.noneDone') }[props.tab];
});
</script>

<template>
    <PageHeader :title="t('nav.activities')" :subtitle="t('activities.subtitle')">
        <button class="btn" @click="adding = true">{{ t('activities.new') }}</button>
    </PageHeader>

    <Panel>
        <Tabs :tabs="tabs" :current="tab" />
        <select v-model="type" class="input mb-4 max-w-40" :aria-label="t('fields.type')">
            <option value="">{{ t('activities.allTypes') }}</option>
            <option v-for="code in codes('activityTypes')" :key="code" :value="code">{{ label('activityTypes', code) }}</option>
        </select>

        <LoadError v-if="list.error" :error="list.error" what="activities" @retry="list.load" />
        <div v-else-if="list.loading && !list.rows.length" class="space-y-4">
            <Skeleton v-for="row in 6" :key="row" class="h-11 w-full" />
        </div>
        <EmptyState v-else-if="!list.rows.length" :title="emptyTitle">
            <button v-if="tab !== 'done' && !type" class="btn" @click="adding = true">{{ t('activities.new') }}</button>
        </EmptyState>
        <div v-else class="transition-opacity" :class="list.loading ? 'opacity-60' : ''">
            <ActivityList :activities="list.rows" @changed="list.load" />
            <Pagination :meta="list.meta" @change="list.goTo" />
        </div>
    </Panel>

    <ActivityFormModal :open="adding" @close="adding = false" @saved="list.load" />
</template>
