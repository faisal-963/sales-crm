<script setup>
import { watch } from 'vue';
import { api } from '../api';
import { refreshActivityCounts } from '../activityCounts';
import { daysFromNow, toDateTimeInput } from '../format';
import { t } from '../kit/i18n';
import { codes, label } from '../labels';
import { land } from '../landed';
import { toast } from '../toast';
import { useCompanyOptions } from '../composables/useCompanyOptions';
import { useForm } from '../composables/useForm';
import CompanySelect from './CompanySelect.vue';
import FormActions from './FormActions.vue';
import FormField from './FormField.vue';
import Modal from './Modal.vue';

/**
 * Plan a follow-up, or edit the one given in `activity`. `company` and `deal` preset where it belongs
 * when the form is opened from their pages; otherwise there is a company field.
 */
const props = defineProps({ open: Boolean, activity: Object, company: Object, deal: Object });
const emit = defineEmits(['close', 'saved']);

const form = useForm({ company_id: '', deal_id: '', type: 'call', subject: '', due_at: '', notes: '' });
const options = useCompanyOptions(() => props.open && form.fields.company_id);

function tomorrowMorning() {
    const day = daysFromNow(1);
    day.setHours(9, 0);
    return toDateTimeInput(day);
}

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        const a = props.activity;
        form.reset(
            a
                ? { company_id: a.company.id, deal_id: a.deal?.id ?? '', type: a.type, subject: a.subject, due_at: toDateTimeInput(a.due_at), notes: a.notes ?? '' }
                : { company_id: props.company?.id ?? '', deal_id: props.deal?.id ?? '', due_at: tomorrowMorning() },
        );
    },
);

async function save() {
    let saved;
    const ok = await form.submit(async ({ company_id, ...data }) => {
        // The input holds local time without a zone; ISO with "Z" tells the server the exact moment.
        data.due_at = new Date(data.due_at).toISOString();
        saved = (await (props.activity ? api.put(`/activities/${props.activity.id}`, data) : api.post('/activities', { company_id, ...data }))).data;
    });
    if (!ok) return;
    land('activities', saved.id);
    toast.success(props.activity ? t('activities.updated') : t('activities.planned'));
    refreshActivityCounts();
    emit('saved');
    emit('close');
}
</script>

<template>
    <Modal :open="open" :title="activity ? t('activities.editTitle') : t('activities.new')" @close="emit('close')">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <FormField v-if="!activity && !company" :label="t('fields.company')" name="company_id" :errors="form.errors" class="sm:col-span-2">
                <!-- another company means another set of deals, so the chosen one is cleared -->
                <CompanySelect v-model="form.fields.company_id" required @choose="form.fields.deal_id = ''" />
            </FormField>
            <FormField :label="t('fields.subject')" name="subject" :errors="form.errors" class="sm:col-span-2">
                <input v-model="form.fields.subject" class="input" maxlength="255" :placeholder="t('activities.subjectHint')" required />
            </FormField>
            <FormField :label="t('fields.type')" name="type" :errors="form.errors">
                <select v-model="form.fields.type" class="input">
                    <option v-for="type in codes('activityTypes')" :key="type" :value="type">{{ label('activityTypes', type) }}</option>
                </select>
            </FormField>
            <FormField :label="t('fields.due')" name="due_at" :errors="form.errors">
                <input v-model="form.fields.due_at" type="datetime-local" class="input" required />
            </FormField>
            <FormField :label="t('fields.deal')" name="deal_id" :errors="form.errors" optional class="sm:col-span-2">
                <select v-model="form.fields.deal_id" class="input" :disabled="!form.fields.company_id">
                    <option value="">{{ t('activities.noDeal') }}</option>
                    <option v-for="d in options.deals" :key="d.id" :value="d.id">{{ d.title }} ({{ label('stages', d.stage) }})</option>
                </select>
            </FormField>
            <FormField :label="t('fields.notes')" name="notes" :errors="form.errors" optional class="sm:col-span-2">
                <textarea v-model="form.fields.notes" rows="3" class="input"></textarea>
            </FormField>
            <FormActions class="sm:col-span-2" :saving="form.saving" @cancel="emit('close')" />
        </form>
    </Modal>
</template>
