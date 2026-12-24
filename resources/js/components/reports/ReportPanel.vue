<script setup>
import { t } from '../../kit/i18n';
import EmptyState from '../EmptyState.vue';
import LoadError from '../LoadError.vue';
import Panel from '../Panel.vue';
import Skeleton from '../Skeleton.vue';

/** The frame of every report: a title, one line that says how to read it, and the Excel button. `report` comes from useResource(). */
defineProps({ title: String, hint: String, report: { type: Object, required: true }, isEmpty: Boolean, empty: String });
defineEmits(['export']);
</script>

<template>
    <Panel :title="title">
        <template #actions>
            <button v-if="report.data && !isEmpty" type="button" class="btn-secondary" @click="$emit('export')">{{ t('reports.export') }}</button>
        </template>
        <p v-if="hint" class="mb-4 text-soft">{{ hint }}</p>
        <LoadError v-if="report.error" :error="report.error" what="report" @retry="report.load" />
        <Skeleton v-else-if="!report.data" class="h-64" />
        <EmptyState v-else-if="isEmpty" :title="empty" />
        <slot v-else />
    </Panel>
</template>
