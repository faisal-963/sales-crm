<script setup>
import { ref } from 'vue';
import { t } from '../kit/i18n';
import { useList } from '../composables/useList';
import ActivityFormModal from './ActivityFormModal.vue';
import ActivityList from './ActivityList.vue';
import EmptyState from './EmptyState.vue';
import LoadError from './LoadError.vue';
import Pagination from './Pagination.vue';
import Panel from './Panel.vue';
import Skeleton from './Skeleton.vue';

/** The follow-ups of one company, open or done, page by page (a long relationship has a long history). */
const props = defineProps({ company: { type: Object, required: true } });

const status = ref('open');
const list = useList('/activities', () => ({ company_id: props.company.id, status: status.value }));
const adding = ref(false);
</script>

<template>
    <Panel :title="t('nav.activities')">
        <template #actions>
            <div class="flex items-center gap-2">
                <select v-model="status" class="input w-auto! py-1!" :aria-label="t('activities.which')">
                    <option value="open">{{ t('activities.open') }}</option>
                    <option value="done">{{ t('activities.done') }}</option>
                </select>
                <button class="btn-secondary btn-small" @click="adding = true">{{ t('activities.add') }}</button>
            </div>
        </template>

        <LoadError v-if="list.error" :error="list.error" what="activities" @retry="list.load" />
        <Skeleton v-else-if="list.loading && !list.rows.length" class="h-20 w-full" />
        <EmptyState v-else-if="!list.rows.length" :title="status === 'open' ? t('activities.noneOpen') : t('activities.noneDone')" />
        <div v-else :class="list.loading ? 'opacity-60' : ''">
            <ActivityList :activities="list.rows" @changed="list.load" />
            <Pagination v-if="list.meta.last_page > 1" :meta="list.meta" @change="list.goTo" />
        </div>
    </Panel>
    <ActivityFormModal :open="adding" :company="company" @close="adding = false" @saved="list.load" />
</template>
