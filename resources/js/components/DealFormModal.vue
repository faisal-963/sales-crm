<script setup>
import { watch } from 'vue';
import { api } from '../api';
import { isolate } from '../format';
import { t } from '../kit/i18n';
import { land } from '../landed';
import { withCurrency } from '../setup';
import { toast } from '../toast';
import { useCompanyOptions } from '../composables/useCompanyOptions';
import { customInput } from '../customFields';
import { useForm } from '../composables/useForm';
import CompanySelect from './CompanySelect.vue';
import CustomFields from './CustomFields.vue';
import FormActions from './FormActions.vue';
import FormField from './FormField.vue';
import Modal from './Modal.vue';

/** Create a deal (at `company`, or with a company field), or edit the one given in `deal`. New deals start in stage "new". */
const props = defineProps({ open: Boolean, deal: Object, company: Object });
const emit = defineEmits(['close', 'saved']);

const form = useForm({ company_id: '', title: '', value: '', contact_id: '', expected_close_date: '', custom: {} });
const options = useCompanyOptions(() => props.open && form.fields.company_id);

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        const d = props.deal;
        form.reset({
            custom: customInput('deal', props.deal),
            ...(d
                ? { company_id: d.company.id, title: d.title, value: d.value, contact_id: d.contact?.id ?? '', expected_close_date: d.expected_close_date ?? '' }
                : { company_id: props.company?.id ?? '' }),
        });
    },
);

async function save() {
    let saved;
    const ok = await form.submit(async ({ company_id, ...data }) => {
        saved = (await (props.deal ? api.put(`/deals/${props.deal.id}`, data) : api.post('/deals', { company_id, ...data }))).data;
    });
    if (!ok) return;
    land('deals', saved.id);
    toast.success(t(props.deal ? 'deals.updated' : 'deals.created', { title: isolate(saved.title) }));
    emit('saved');
    emit('close');
}
</script>

<template>
    <Modal :open="open" :title="deal ? t('deals.editTitle') : company ? t('deals.newWith', { name: isolate(company.name) }) : t('deals.new')" @close="emit('close')">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <FormField v-if="!deal && !company" :label="t('fields.company')" name="company_id" :errors="form.errors" class="sm:col-span-2">
                <!-- another company means another set of contacts, so the chosen one is cleared -->
                <CompanySelect v-model="form.fields.company_id" required @choose="form.fields.contact_id = ''" />
            </FormField>
            <FormField :label="t('fields.title')" name="title" :errors="form.errors" class="sm:col-span-2">
                <input v-model="form.fields.title" class="input" maxlength="255" required />
            </FormField>
            <FormField :label="withCurrency(t('fields.value'))" name="value" :errors="form.errors">
                <input v-model="form.fields.value" type="number" min="0" step="0.01" class="input" required />
            </FormField>
            <FormField :label="t('fields.expectedClose')" name="expected_close_date" :errors="form.errors" optional>
                <input v-model="form.fields.expected_close_date" type="date" class="input" />
            </FormField>
            <FormField :label="t('fields.contact')" name="contact_id" :errors="form.errors" optional class="sm:col-span-2">
                <select v-model="form.fields.contact_id" class="input" :disabled="!form.fields.company_id">
                    <option value="">{{ t('deals.noContact') }}</option>
                    <option v-for="contact in options.contacts" :key="contact.id" :value="contact.id">{{ contact.name }}</option>
                </select>
            </FormField>
            <CustomFields v-model="form.fields.custom" entity="deal" :errors="form.errors" />
            <FormActions class="sm:col-span-2" :saving="form.saving" @cancel="emit('close')" />
        </form>
    </Modal>
</template>
