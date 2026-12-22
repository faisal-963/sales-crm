<script setup>
import { computed } from 'vue';
import { t } from '../kit/i18n';
import { label } from '../labels';
import StepBar from './StepBar.vue';

/** The life of a quote. "Pending approval" is only a step while the quote is in it; the last one is how it ended. */
const props = defineProps({ status: { type: String, required: true } });

const steps = computed(() => {
    const keys = ['draft', ...(props.status === 'pending_approval' ? ['pending_approval'] : []), 'approved', 'sent', props.status === 'declined' ? 'declined' : 'accepted'];
    const current = keys.indexOf(props.status);
    return keys.map((key, index) => ({
        key,
        label: label('quoteStatuses', key),
        // Declined can also come from an earlier status (another quote won the deal), so only that step is filled.
        reached: props.status === 'declined' ? index === current : index <= current,
        current: index === current,
    }));
});
</script>

<template>
    <StepBar :steps="steps" :label="t('quotes.steps')" :over="status === 'declined'" />
</template>
