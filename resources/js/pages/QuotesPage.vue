<script setup>
import { computed, ref, watch } from 'vue';
import { auth } from '../auth';
import { t } from '../kit/i18n';
import { codes, label } from '../labels';
import { useList } from '../composables/useList';
import ListTable from '../components/ListTable.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import QuoteRow from '../components/QuoteRow.vue';
import SearchInput from '../components/SearchInput.vue';
import Tabs from '../components/Tabs.vue';

const props = defineProps({ tab: String }); // 'all' or 'awaiting', from the URL (?tab=awaiting), see router.js

const search = ref('');
const status = ref('');
const awaiting = computed(() => props.tab === 'awaiting' && auth.leadsTeam);
const list = useList('/quotes', () => ({ search: search.value, status: status.value, awaiting_me: awaiting.value }));

// Quotes awaiting approval all have the same status, so the status filter is hidden and cleared there.
watch(awaiting, () => (status.value = ''));

const tabs = computed(() => [
    { key: 'all', label: t('quotes.all'), to: '/quotes' },
    { key: 'awaiting', label: t('quotes.awaiting'), to: '/quotes?tab=awaiting' },
]);
</script>

<template>
    <PageHeader :title="t('nav.quotes')" :subtitle="t('quotes.subtitle')">
        <RouterLink to="/quotes/new" class="btn">{{ t('quotes.new') }}</RouterLink>
    </PageHeader>

    <Panel>
        <Tabs v-if="auth.leadsTeam" :tabs="tabs" :current="awaiting ? 'awaiting' : 'all'" />
        <div class="mb-4 flex flex-wrap gap-2">
            <SearchInput v-model="search" :placeholder="t('quotes.search')" :aria-label="t('quotes.searchLabel')" class="max-w-xs" />
            <select v-if="!awaiting" v-model="status" class="input max-w-48" :aria-label="t('fields.status')">
                <option value="">{{ t('quotes.allStatuses') }}</option>
                <option v-for="code in codes('quoteStatuses')" :key="code" :value="code">{{ label('quoteStatuses', code) }}</option>
            </select>
        </div>

        <ListTable :list="list" :columns="8" :what="awaiting ? 'awaiting' : 'quotes'" :filtered="Boolean(search || status)">
            <template #head>
                <th>{{ t('fields.number') }}</th>
                <th>{{ t('fields.company') }}</th>
                <th>{{ t('fields.deal') }}</th>
                <th>{{ t('fields.status') }}</th>
                <th class="num">{{ t('fields.discount') }}</th>
                <th class="num">{{ t('fields.total') }}</th>
                <th>{{ t('fields.validUntil') }}</th>
                <th>{{ t('fields.createdBy') }}</th>
            </template>
            <template #empty><RouterLink v-if="!awaiting" to="/quotes/new" class="btn">{{ t('quotes.new') }}</RouterLink></template>
            <QuoteRow v-for="quote in list.rows" :key="quote.id" :quote="quote" full />
        </ListTable>
    </Panel>
</template>
