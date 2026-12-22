<script setup>
import { ref, watch } from 'vue';
import { t } from '../kit/i18n';
import Modal from './Modal.vue';

/**
 * "Are you sure?" dialog for deletes and other big steps. It runs `action` itself so it can show the API's answer:
 * if the server refuses (409 "This company still has deals"), the reason appears inside the dialog.
 * The slot is for a choice that belongs to the question. Emits `done` after a successful action, then `close`.
 */
const props = defineProps({
    open: Boolean,
    title: String,
    message: String,
    confirmLabel: String, // "Delete" when left out
    danger: { type: Boolean, default: true }, // red button; false for a confirmation that is not destructive
    action: { type: Function, required: true },
});
const emit = defineEmits(['close', 'done']);

const busy = ref(false);
const error = ref('');

watch(
    () => props.open,
    (open) => {
        if (open) error.value = '';
    },
);

async function confirm() {
    busy.value = true;
    error.value = '';
    try {
        await props.action();
        emit('done');
        emit('close');
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Modal :open="open" :title="title ?? t('common.areYouSure')" @close="emit('close')">
        <p>{{ message }}</p>
        <slot v-if="!error" />
        <p v-if="error" class="notice notice-danger mt-4" role="alert">{{ error }}</p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="emit('close')">{{ error ? t('common.close') : t('common.cancel') }}</button>
            <button v-if="!error" type="button" :class="danger ? 'btn-danger' : 'btn'" :disabled="busy" @click="confirm">
                {{ busy ? t('common.working') : (confirmLabel ?? t('common.delete')) }}
            </button>
        </div>
    </Modal>
</template>
