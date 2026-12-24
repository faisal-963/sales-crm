<script setup>
import { computed } from 'vue';
import PageHeader from '../components/PageHeader.vue';
import Tabs from '../components/Tabs.vue';
import { t } from '../kit/i18n';
import { REPORTS } from '../reportTabs';

defineProps({ tab: { type: String, required: true } }); // from ?tab=, see router.js

const tabs = computed(() => Object.keys(REPORTS).map((key) => ({ key, label: t(`reports.tabs.${key}`), to: `/reports?tab=${key}` })));
</script>

<template>
    <PageHeader :title="t('nav.reports')" :subtitle="t('reports.subtitle')" />
    <Tabs :tabs="tabs" :current="tab" />
    <component :is="REPORTS[tab]" />
</template>
