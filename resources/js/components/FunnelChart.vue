<script setup>
import { computed } from 'vue';
import { money } from '../format';
import { t } from '../kit/i18n';
import PieceBar from '../kit/PieceBar.vue';
import { label } from '../labels';

/** The open stages as bars, sized against the largest. Each row leads to its lane on the board. `stages` = [{ key, count, value }]. */
const props = defineProps({ stages: { type: Array, required: true } });

const largest = computed(() => Math.max(...props.stages.map((stage) => Number(stage.value)), 1)); // at least 1: no division by zero
</script>

<template>
    <ol class="space-y-1">
        <li v-for="stage in stages" :key="stage.key">
            <RouterLink :to="`/pipeline?stage=${stage.key}`" class="-mx-2 grid grid-cols-[1fr_auto] items-center gap-x-4 px-2 py-1.5 transition-colors hover:bg-paper sm:grid-cols-[8.5rem_1fr_6.5rem]">
                <span class="leading-snug font-semibold">
                    {{ label('stages', stage.key) }}
                    <span class="block text-sm font-normal text-soft">{{ t('deals.count', { n: stage.count }) }}</span>
                </span>
                <!-- The amount is written next to it, so the bar itself is hidden from screen readers. -->
                <PieceBar class="order-last col-span-full sm:order-none sm:col-span-1" :percent="(Number(stage.value) / largest) * 100" aria-hidden="true" />
                <span class="text-end tabular-nums">{{ money(stage.value) }}</span>
            </RouterLink>
        </li>
    </ol>
</template>
