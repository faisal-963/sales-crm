<script setup>
import { watch } from 'vue';
import { api } from '../api';
import { auth } from '../auth';
import { isolate } from '../format';
import { t } from '../kit/i18n';
import { codes, label } from '../labels';
import { land } from '../landed';
import { toast } from '../toast';
import { customInput } from '../customFields';
import { useForm } from '../composables/useForm';
import CustomFields from './CustomFields.vue';
import FormActions from './FormActions.vue';
import FormField from './FormField.vue';
import Modal from './Modal.vue';
import OwnerSelect from './OwnerSelect.vue';

/** Create a company, or edit the one given in `company`. Emits `saved` with the API's answer. */
const props = defineProps({ open: Boolean, company: Object });
const emit = defineEmits(['close', 'saved']);

const form = useForm({ name: '', type: 'lead', industry: '', email: '', phone: '', website: '', city: '', notes: '', owner_id: '', custom: {} });

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        const c = props.company;
        form.reset({
            custom: customInput('company', props.company),
            ...(c
                ? {
                      name: c.name,
                      type: c.type,
                      industry: c.industry ?? '',
                      email: c.email ?? '',
                      phone: c.phone ?? '',
                      website: c.website ?? '',
                      city: c.city ?? '',
                      notes: c.notes ?? '',
                      owner_id: c.owner.id,
                  }
                : { owner_id: auth.user.id }),
        });
    },
);

async function save() {
    let saved;
    const ok = await form.submit(async (data) => {
        // Reps may not set an owner, so the field is left out for them (the API then keeps or picks the owner itself).
        if (!auth.can('assign_owner')) delete data.owner_id;
        saved = (await (props.company ? api.put(`/companies/${props.company.id}`, data) : api.post('/companies', data))).data;
    });
    if (!ok) return;
    land('companies', saved.id);
    toast.success(t(props.company ? 'companies.updated' : 'companies.created', { name: isolate(saved.name) }));
    emit('saved', saved);
    emit('close');
}
</script>

<template>
    <Modal :open="open" :title="company ? t('companies.editTitle', { name: isolate(company.name) }) : t('companies.new')" wide @close="emit('close')">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <FormField :label="t('fields.name')" name="name" :errors="form.errors">
                <input v-model="form.fields.name" class="input" maxlength="255" required />
            </FormField>
            <FormField :label="t('fields.type')" name="type" :errors="form.errors" :hint="t('companies.typeHint')">
                <select v-model="form.fields.type" class="input">
                    <option v-for="type in codes('companyTypes')" :key="type" :value="type">{{ label('companyTypes', type) }}</option>
                </select>
            </FormField>
            <FormField :label="t('fields.industry')" name="industry" :errors="form.errors" optional>
                <input v-model="form.fields.industry" class="input" />
            </FormField>
            <FormField :label="t('fields.city')" name="city" :errors="form.errors" optional>
                <input v-model="form.fields.city" class="input" />
            </FormField>
            <FormField :label="t('fields.email')" name="email" :errors="form.errors" optional>
                <input v-model="form.fields.email" type="email" class="input" />
            </FormField>
            <FormField :label="t('fields.phone')" name="phone" :errors="form.errors" optional>
                <input v-model="form.fields.phone" type="tel" class="input" />
            </FormField>
            <FormField :label="t('fields.website')" name="website" :errors="form.errors" optional :class="auth.can('assign_owner') ? '' : 'sm:col-span-2'">
                <input v-model="form.fields.website" class="input" dir="ltr" placeholder="https://example.com" />
            </FormField>
            <FormField v-if="auth.can('assign_owner')" :label="t('fields.owner')" name="owner_id" :errors="form.errors" :hint="t('companies.ownerHint')">
                <OwnerSelect v-model="form.fields.owner_id" :current="company?.owner" />
            </FormField>
            <CustomFields v-model="form.fields.custom" entity="company" :errors="form.errors" />
            <FormField :label="t('fields.notes')" name="notes" :errors="form.errors" optional class="sm:col-span-2">
                <textarea v-model="form.fields.notes" rows="3" class="input"></textarea>
            </FormField>
            <FormActions class="sm:col-span-2" :saving="form.saving" @cancel="emit('close')" />
        </form>
    </Modal>
</template>
