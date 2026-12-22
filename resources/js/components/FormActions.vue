<script setup>
import { t } from '../kit/i18n';

/** Save / Cancel at the bottom of a form in a Modal. */
defineProps({ saving: Boolean, label: String });
defineEmits(['cancel']);
</script>

<template>
    <div class="flex justify-end gap-2 pt-2">
        <button type="button" class="btn-secondary" @click="$emit('cancel')">{{ t('common.cancel') }}</button>
        <button class="btn" :disabled="saving">{{ saving ? t('common.saving') : (label ?? t('common.save')) }}</button>
    </div>
</template>
