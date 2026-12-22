<script setup>
import { ref } from 'vue';
import { t } from '../kit/i18n';

/** A "try this" line for a feature that is easy to miss. Once dismissed it stays away, remembered per `id` in this browser. */
const props = defineProps({ id: { type: String, required: true } });

const key = `hint_seen_${props.id}`;
const seen = ref(Boolean(localStorage.getItem(key)));

function dismiss() {
    localStorage.setItem(key, '1');
    seen.value = true;
}
</script>

<template>
    <p v-if="!seen" class="notice notice-act mb-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2!">
        <span><slot /></span>
        <button type="button" class="row-action" @click="dismiss">{{ t('common.gotIt') }}</button>
    </p>
</template>
