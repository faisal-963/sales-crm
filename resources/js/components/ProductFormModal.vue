<script setup>
import { watch } from 'vue';
import { api } from '../api';
import { isolate } from '../format';
import { t } from '../kit/i18n';
import { land } from '../landed';
import { withCurrency } from '../setup';
import { toast } from '../toast';
import { useForm } from '../composables/useForm';
import FormActions from './FormActions.vue';
import FormField from './FormField.vue';
import Modal from './Modal.vue';

/** Create a product, or edit the one given in `product`. */
const props = defineProps({ open: Boolean, product: Object });
const emit = defineEmits(['close', 'saved']);

const form = useForm({ name: '', unit_price: '' });

watch(
    () => props.open,
    (open) => open && form.reset(props.product ? { name: props.product.name, unit_price: props.product.unit_price } : {}),
);

async function save() {
    let saved;
    const ok = await form.submit(async (data) => {
        saved = (await (props.product ? api.put(`/products/${props.product.id}`, data) : api.post('/products', data))).data;
    });
    if (!ok) return;
    land('products', saved.id);
    toast.success(t('products.saved', { name: isolate(saved.name) }));
    emit('saved');
    emit('close');
}
</script>

<template>
    <Modal :open="open" :title="product ? t('products.editTitle', { name: isolate(product.name) }) : t('products.new')" @close="emit('close')">
        <form class="space-y-4" @submit.prevent="save">
            <FormField :label="t('fields.name')" name="name" :errors="form.errors">
                <input v-model="form.fields.name" class="input" maxlength="255" required />
            </FormField>
            <FormField :label="withCurrency(t('fields.unitPrice'))" name="unit_price" :errors="form.errors" :hint="product ? t('products.priceHint') : ''">
                <input v-model="form.fields.unit_price" type="number" min="0" step="0.01" class="input" placeholder="0.00" required />
            </FormField>
            <FormActions :saving="form.saving" @cancel="emit('close')" />
        </form>
    </Modal>
</template>
