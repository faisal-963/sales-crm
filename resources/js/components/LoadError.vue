<script setup>
import { t } from '../kit/i18n';
import EmptyState from './EmptyState.vue';

/** What a page shows when its data could not be loaded. A 404 gets no "Try again": repeating it would not help. */
defineProps({
    error: Object, // ApiError
    what: { type: String, default: 'page' }, // a key under errors.load in the messages
});
defineEmits(['retry']);
</script>

<template>
    <EmptyState error :title="error.status === 404 ? t('errors.nothingHere') : t(`errors.load.${what}`)" :message="error.message">
        <slot />
        <button v-if="error.status !== 404" class="btn-secondary" @click="$emit('retry')">{{ t('common.tryAgain') }}</button>
    </EmptyState>
</template>
