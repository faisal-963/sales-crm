<script setup>
import { watch } from 'vue';
import { useForm } from '../composables/useForm';
import FormActions from './FormActions.vue';
import FormField from './FormField.vue';
import Modal from './Modal.vue';

/**
 * Dialog that asks for one piece of text before an action: why a deal was lost, why a quote is rejected,
 * how a call went. `name` is the API's field name, so a 422 message appears under the box.
 * `action(text)` sends the request; on failure the dialog stays open with what was typed.
 */
const props = defineProps({
    open: Boolean,
    title: String,
    message: String,
    label: String,
    name: { type: String, required: true },
    confirmLabel: String,
    optional: Boolean,
    suggestions: { type: Array, default: () => [] }, // texts to pick with one press
    action: { type: Function, required: true },
});
const emit = defineEmits(['close', 'done']);

const form = useForm({ text: '' });

watch(
    () => props.open,
    (open) => open && form.reset(),
);

async function submit() {
    const sent = await form.submit(({ text }) => props.action(text.trim()));
    if (!sent) return;
    emit('done');
    emit('close');
}
</script>

<template>
    <Modal :open="open" :title="title" @close="emit('close')">
        <form class="space-y-4" @submit.prevent="submit">
            <p v-if="message">{{ message }}</p>
            <FormField :label="label" :name="name" :errors="form.errors" :optional="optional">
                <textarea v-model="form.fields.text" rows="3" class="input" :required="!optional" @keydown.ctrl.enter="$event.target.form.requestSubmit()"></textarea>
            </FormField>
            <div v-if="suggestions.length" class="flex flex-wrap gap-2">
                <button v-for="text in suggestions" :key="text" type="button" class="border border-line px-2.5 py-1 text-sm hover:border-act hover:text-act" @click="form.fields.text = text">{{ text }}</button>
            </div>
            <FormActions :saving="form.saving" :label="confirmLabel" @cancel="emit('close')" />
        </form>
    </Modal>
</template>
