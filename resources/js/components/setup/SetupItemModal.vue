<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { isolate } from '../../format';
import { t } from '../../kit/i18n';
import { nameOf } from '../../setup';
import { toast } from '../../toast';
import { useForm } from '../../composables/useForm';
import FormActions from '../FormActions.vue';
import FormField from '../FormField.vue';
import Modal from '../Modal.vue';

/**
 * Add or edit one stage, type or field. `item` is the one being edited, or null for a new one;
 * `fixedValues` go along with a new one (which list a type is for, which records a field is on).
 */
const props = defineProps({
    open: Boolean,
    kind: { type: String, required: true }, // 'stages', 'choices' or 'fields'
    item: Object,
    fixedValues: Object,
    admin: { type: Object, required: true },
});
const emit = defineEmits(['close']);

const FIELD_TYPES = ['text', 'number', 'date', 'choice', 'yes_no'];

const form = useForm({ name: '', probability: 50, on_quote_sent: false, type: 'text', required: false, options: [] });
const optionList = ref(null);
const isOpenStage = computed(() => props.kind === 'stages' && props.item?.open !== false);
const hasOptions = computed(() => props.kind === 'fields' && form.fields.type === 'choice');

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        const i = props.item;
        const options = (i?.options ?? []).map((option) => ({ key: option.key, name: nameOf(option) }));
        form.reset({ ...(i && { name: nameOf(i), probability: i.probability, on_quote_sent: i.on_quote_sent, type: i.type, required: i.required }), options: options.length ? options : [{ name: '' }, { name: '' }] });
    },
);

async function addOption() {
    form.fields.options.push({ name: '' });
    await nextTick();
    optionList.value.querySelector('li:last-child input').focus();
}

function payload({ name, probability, on_quote_sent, type, required, options }) {
    if (props.kind === 'choices') return { name };
    if (props.kind === 'stages') return isOpenStage.value ? { name, probability, on_quote_sent } : { name };
    return { name, required, ...(!props.item && { type }), ...(type === 'choice' && { options: options.filter((option) => option.name.trim()) }) };
}

async function save() {
    const ok = await form.submit((data) => props.admin.save(props.kind, props.item?.id, { ...payload(data), ...(!props.item && props.fixedValues) }));
    if (!ok) return;
    toast.success(t('setup.saved', { name: isolate(form.fields.name) }));
    emit('close');
}
</script>

<template>
    <Modal :open="open" :title="item ? t('setup.editTitle', { name: isolate(nameOf(item)) }) : t(`setup.add.${kind}`)" @close="emit('close')">
        <form class="space-y-4" @submit.prevent="save">
            <FormField :label="t('fields.name')" name="name" :errors="form.errors">
                <input v-model="form.fields.name" class="input" :maxlength="kind === 'fields' ? 60 : 40" required />
            </FormField>

            <template v-if="isOpenStage">
                <FormField :label="t('setup.probability')" name="probability" :errors="form.errors" :hint="t('setup.probabilityHint')">
                    <input v-model="form.fields.probability" type="number" min="0" max="100" step="1" class="input" required />
                </FormField>
                <label class="flex items-start gap-2">
                    <input v-model="form.fields.on_quote_sent" type="checkbox" class="mt-1.5" />
                    <span>{{ t('setup.onQuoteSent') }}</span>
                </label>
            </template>

            <template v-if="kind === 'fields'">
                <FormField :label="t('setup.fieldType')" name="type" :errors="form.errors" :hint="t(item ? 'setup.typeFixed' : `setup.typeHints.${form.fields.type}`)">
                    <select v-model="form.fields.type" class="input" :disabled="Boolean(item)">
                        <option v-for="type in FIELD_TYPES" :key="type" :value="type">{{ t(`setup.types.${type}`) }}</option>
                    </select>
                </FormField>
                <fieldset v-if="hasOptions">
                    <legend class="mb-1 font-semibold">{{ t('setup.options') }}</legend>
                    <ul ref="optionList" class="space-y-1">
                        <li v-for="(option, index) in form.fields.options" :key="index">
                            <span class="flex gap-1">
                                <!-- Enter adds the next option instead of saving -->
                                <input v-model="option.name" class="input" maxlength="60" :aria-label="t('setup.option', { index: index + 1 })" @keydown.enter.prevent="addOption" />
                                <button type="button" class="row-action-danger text-xl!" :aria-label="t('setup.removeOption', { index: index + 1 })" :disabled="form.fields.options.length === 1" @click="form.fields.options.splice(index, 1)">&times;</button>
                            </span>
                        </li>
                    </ul>
                    <p v-for="(messages, name) in form.errors" v-show="name.startsWith('options')" :key="name" class="mt-1 text-sm text-danger" role="alert">{{ messages[0] }}</p>
                    <button type="button" class="row-action mt-1" @click="addOption">+ {{ t('setup.addOption') }}</button>
                </fieldset>
                <label class="flex items-start gap-2">
                    <input v-model="form.fields.required" type="checkbox" class="mt-1.5" />
                    <span>{{ t('setup.required') }}</span>
                </label>
            </template>

            <FormActions :saving="form.saving" @cancel="emit('close')" />
        </form>
    </Modal>
</template>
