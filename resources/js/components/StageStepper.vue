<script setup>
import { computed } from 'vue';
import { allowedStages } from '../deals';
import { t } from '../kit/i18n';
import { codes, label } from '../labels';
import StepBar from './StepBar.vue';

/**
 * Where a deal stands in the pipeline. Steps the user may move the deal to are buttons.
 * The last step shows how the deal ended: "Won" (also the goal while it is open) or "Lost".
 */
const props = defineProps({ deal: { type: Object, required: true }, disabled: Boolean });
defineEmits(['move']);

const steps = computed(() => {
    const lost = props.deal.stage === 'lost';
    const keys = codes('stages').filter((key) => key !== (lost ? 'won' : 'lost'));
    const current = keys.indexOf(props.deal.stage);
    const allowed = allowedStages(props.deal);

    return keys.map((key, index) => ({
        key,
        label: label('stages', key),
        // A lost deal may never have reached the middle stages, so only its last step is filled.
        reached: lost ? index === current : index <= current,
        current: index === current,
        title: allowed.includes(key) ? t('deals.moveToStage', { stage: label('stages', key) }) : undefined,
    }));
});
</script>

<template>
    <StepBar :steps="steps" :label="t('deals.stepper')" :disabled="disabled" :over="deal.stage === 'lost'" @choose="(stage) => $emit('move', stage)" />
</template>
