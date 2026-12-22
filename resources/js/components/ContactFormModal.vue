<script setup>
import { watch } from 'vue';
import { api } from '../api';
import { isolate } from '../format';
import { t } from '../kit/i18n';
import { land } from '../landed';
import { toast } from '../toast';
import { customInput } from '../customFields';
import { useForm } from '../composables/useForm';
import CompanySelect from './CompanySelect.vue';
import CustomFields from './CustomFields.vue';
import FormActions from './FormActions.vue';
import FormField from './FormField.vue';
import Modal from './Modal.vue';

/**
 * Create a contact, or edit the one given in `contact`. `company` fixes the company (opened from its page);
 * without it a new contact gets a company field. A contact cannot move to another company.
 */
const props = defineProps({ open: Boolean, contact: Object, company: Object });
const emit = defineEmits(['close', 'saved']);

const form = useForm({ company_id: '', name: '', job_title: '', email: '', phone: '', custom: {} });

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        const c = props.contact;
        form.reset({
            custom: customInput('contact', props.contact),
            ...(c
                ? { name: c.name, job_title: c.job_title ?? '', email: c.email ?? '', phone: c.phone ?? '' }
                : { company_id: props.company?.id ?? '' }),
        });
    },
);

async function save() {
    let saved;
    const ok = await form.submit(async ({ company_id, ...data }) => {
        saved = (await (props.contact ? api.put(`/contacts/${props.contact.id}`, data) : api.post('/contacts', { company_id, ...data }))).data;
    });
    if (!ok) return;
    land('contacts', saved.id);
    toast.success(t(props.contact ? 'contacts.updated' : 'contacts.created', { name: isolate(saved.name) }));
    emit('saved');
    emit('close');
}
</script>

<template>
    <Modal :open="open" :title="contact ? t('contacts.editTitle', { name: isolate(contact.name) }) : company ? t('contacts.newAt', { name: isolate(company.name) }) : t('contacts.new')" @close="emit('close')">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <FormField v-if="!contact && !company" :label="t('fields.company')" name="company_id" :errors="form.errors" class="sm:col-span-2">
                <CompanySelect v-model="form.fields.company_id" required />
            </FormField>
            <FormField :label="t('fields.name')" name="name" :errors="form.errors">
                <input v-model="form.fields.name" class="input" maxlength="255" required />
            </FormField>
            <FormField :label="t('fields.jobTitle')" name="job_title" :errors="form.errors" optional>
                <input v-model="form.fields.job_title" class="input" />
            </FormField>
            <FormField :label="t('fields.email')" name="email" :errors="form.errors" optional>
                <input v-model="form.fields.email" type="email" class="input" />
            </FormField>
            <FormField :label="t('fields.phone')" name="phone" :errors="form.errors" optional>
                <input v-model="form.fields.phone" type="tel" class="input" />
            </FormField>
            <CustomFields v-model="form.fields.custom" entity="contact" :errors="form.errors" />
            <FormActions class="sm:col-span-2" :saving="form.saving" @cancel="emit('close')" />
        </form>
    </Modal>
</template>
