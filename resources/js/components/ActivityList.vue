<script setup>
import { ref } from 'vue';
import { api } from '../api';
import { refreshActivityCounts } from '../activityCounts';
import { auth } from '../auth';
import { dateTime, isolate } from '../format';
import { t } from '../kit/i18n';
import { isLanded, land } from '../landed';
import { toast } from '../toast';
import ActivityFormModal from './ActivityFormModal.vue';
import ConfirmDialog from './ConfirmDialog.vue';
import StatusBadge from './StatusBadge.vue';
import TextPromptModal from './TextPromptModal.vue';

/**
 * Rows of follow-ups with everything you can do to one: complete, edit, reopen, delete.
 * Used by the dashboard, the deal and company pages and the Follow-ups page.
 * `quick` (dashboard) completes with one click instead of asking for an outcome and hides the other actions.
 * Emits `changed` after every change so the parent reloads its data.
 */
defineProps({ activities: { type: Array, required: true }, quick: Boolean });
const emit = defineEmits(['changed']);

const editing = ref(null);
const completing = ref(null);
const deleting = ref(null);
const busyId = ref(null); // the row whose one-click request is running

function changed(message, id) {
    if (id) land('activities', id);
    toast.success(message);
    refreshActivityCounts();
    emit('changed');
}

/** For the actions that need no dialog. */
async function run(activity, action, message) {
    busyId.value = activity.id;
    try {
        await api.post(`/activities/${activity.id}/${action}`);
        changed(message, activity.id);
    } catch (e) {
        toast.error(e.message);
    } finally {
        busyId.value = null;
    }
}
</script>

<template>
    <ul class="divide-y divide-line">
        <li v-for="a in activities" :key="a.id" class="flex flex-wrap items-start gap-x-4 gap-y-1 py-2.5 first:pt-0 last:pb-0" :class="{ land: isLanded('activities', a.id) }">
            <div class="min-w-48 flex-1">
                <p :class="a.status === 'done' ? 'text-soft' : 'font-semibold'">
                    <StatusBadge of="activityTypes" :value="a.type" class="me-1.5" />
                    <bdi>{{ a.subject }}</bdi>
                </p>
                <p class="mt-0.5 text-sm text-soft">
                    <RouterLink :to="`/companies/${a.company.id}`" class="quiet-link inline-block"><bdi>{{ a.company.name }}</bdi></RouterLink>
                    <template v-if="a.deal">
                        · <RouterLink :to="`/deals/${a.deal.id}`" class="quiet-link inline-block"><bdi>{{ a.deal.title }}</bdi></RouterLink>
                    </template>
                    <template v-if="auth.leadsTeam"> · <bdi class="inline-block">{{ a.assignee.name }}</bdi></template>
                </p>
                <p v-if="a.notes && !quick" class="mt-1 text-sm whitespace-pre-line text-soft own-direction">{{ a.notes }}</p>
                <p v-if="a.outcome" class="mt-1 text-sm whitespace-pre-line"><span class="font-semibold">{{ t('activities.outcome') }}</span> <bdi>{{ a.outcome }}</bdi></p>
            </div>

            <div class="flex flex-wrap items-center gap-1">
                <p class="me-2 text-sm tabular-nums" :class="a.status === 'overdue' ? 'font-semibold text-danger' : 'text-soft'">
                    <template v-if="a.status === 'done'">{{ t('activities.doneAt', { date: dateTime(a.completed_at) }) }}</template>
                    <template v-else-if="a.status === 'overdue'">{{ t('activities.overdueSince', { date: dateTime(a.due_at) }) }}</template>
                    <template v-else>{{ dateTime(a.due_at) }}</template>
                </p>
                <button v-if="a.status === 'done'" class="row-action" :disabled="busyId === a.id" @click="run(a, 'reopen', t('activities.reopened'))">{{ t('activities.reopen') }}</button>
                <button v-else-if="quick" class="btn-secondary btn-small" :disabled="busyId === a.id" :aria-label="t('activities.markDoneLabel', { subject: isolate(a.subject) })" @click="run(a, 'complete', t('activities.completed'))">
                    {{ t('activities.markDone') }}
                </button>
                <template v-else>
                    <button class="row-action" @click="completing = a">{{ t('activities.markDone') }}</button>
                    <button class="row-action" @click="editing = a">{{ t('common.edit') }}</button>
                </template>
                <button v-if="!quick" class="row-action-danger" @click="deleting = a">{{ t('common.delete') }}</button>
            </div>
        </li>
    </ul>

    <ActivityFormModal :open="Boolean(editing)" :activity="editing" @close="editing = null" @saved="emit('changed')" />
    <TextPromptModal
        :open="Boolean(completing)"
        :title="t('activities.markDoneTitle')"
        :message="completing?.subject"
        :label="t('activities.howDidItGo')"
        name="outcome"
        optional
        :confirm-label="t('activities.markDone')"
        :action="(outcome) => api.post(`/activities/${completing.id}/complete`, { outcome })"
        @close="completing = null"
        @done="changed(t('activities.completed'), completing.id)"
    />
    <ConfirmDialog
        :open="Boolean(deleting)"
        :title="t('activities.deleteTitle')"
        :message="deleting ? t('activities.deleteText', { subject: isolate(deleting.subject) }) : ''"
        :action="() => api.del(`/activities/${deleting.id}`)"
        @close="deleting = null"
        @done="changed(t('activities.deleted'))"
    />
</template>
