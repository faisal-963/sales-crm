<script setup>
import { ref } from 'vue';
import { t } from '../../kit/i18n';
import EmptyState from '../EmptyState.vue';
import Panel from '../Panel.vue';
import SetupItemModal from './SetupItemModal.vue';
import SetupList from './SetupList.vue';

/** One list of the Customize page with everything you can do to it: add, edit, order, delete. */
defineProps({
    title: { type: String, required: true },
    hint: String,
    kind: { type: String, required: true }, // 'stages', 'choices' or 'fields'
    items: { type: Array, required: true },
    usage: { type: Function, required: true },
    fixedValues: Object, // sent along with a new item
    admin: { type: Object, required: true },
});

const editing = ref(null); // the item, or {} for a new one
</script>

<template>
    <Panel :title="title">
        <template #actions><button type="button" class="btn-secondary btn-small" @click="editing = {}">{{ t(`setup.add.${kind}`) }}</button></template>
        <p v-if="hint" class="mb-2 text-soft">{{ hint }}</p>
        <EmptyState v-if="!items.length" :title="t('setup.noFields')" />
        <SetupList v-else :kind="kind" :items="items" :usage="usage" :admin="admin" @edit="editing = $event">
            <template #note="{ item }"><slot name="note" :item="item" /></template>
        </SetupList>
        <SetupItemModal :open="Boolean(editing)" :kind="kind" :item="editing?.id ? editing : null" :fixed-values="fixedValues" :admin="admin" @close="editing = null" />
    </Panel>
</template>
