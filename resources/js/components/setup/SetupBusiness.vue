<script setup>
import { t } from '../../kit/i18n';
import { toast } from '../../toast';
import { useForm } from '../../composables/useForm';
import FormField from '../FormField.vue';
import Panel from '../Panel.vue';

/** Who the quotes come from, the currency, and how much discount each role may give. */
const props = defineProps({ admin: { type: Object, required: true } });

const form = useForm({ ...props.admin.data.business });

async function save() {
    if (await form.submit(props.admin.saveBusiness)) toast.success(t('setup.businessSaved'));
}
</script>

<template>
    <Panel class="max-w-3xl">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <FormField :label="t('setup.sellerName')" name="seller_name" :errors="form.errors" :hint="t('setup.sellerHint')">
                <input v-model="form.fields.seller_name" class="input" maxlength="120" required />
            </FormField>
            <FormField :label="t('setup.sellerDetails')" name="seller_details" :errors="form.errors" :hint="t('setup.sellerDetailsHint')" optional>
                <input v-model="form.fields.seller_details" class="input" maxlength="255" />
            </FormField>
            <FormField :label="t('setup.currency')" name="currency" :errors="form.errors" :hint="t('setup.currencyHint')" optional class="sm:col-span-2 sm:max-w-1/2">
                <input v-model="form.fields.currency" class="input" maxlength="8" />
            </FormField>
            <FormField :label="t('setup.discountRep')" name="discount_rep" :errors="form.errors" :hint="t('setup.discountHint')">
                <input v-model="form.fields.discount_rep" type="number" min="0" max="100" step="0.01" class="input" required />
            </FormField>
            <FormField :label="t('setup.discountManager')" name="discount_manager" :errors="form.errors">
                <input v-model="form.fields.discount_manager" type="number" min="0" max="100" step="0.01" class="input" required />
            </FormField>
            <div class="text-end sm:col-span-2"><button class="btn" :disabled="form.saving">{{ form.saving ? t('common.saving') : t('common.save') }}</button></div>
        </form>
    </Panel>
</template>
