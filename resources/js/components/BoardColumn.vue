<script setup>
import { ref } from 'vue';
import { isClosedStage } from '../deals';
import { money, percent } from '../format';
import { t } from '../kit/i18n';
import { label } from '../labels';

/**
 * One lane of the board: header with count and total, and the cards in the slot.
 * `dragging` is true while any card is being dragged, `canDrop` when that card may move here.
 */
const props = defineProps({ stage: { type: Object, required: true }, dragging: Boolean, canDrop: Boolean });
const emit = defineEmits(['drop']);

const isOver = ref(false);
const isClosed = isClosedStage(props.stage.key);

// The browser refuses a drop unless dragover is cancelled, so only allowed lanes cancel it.
// dragenter too: a quick flick can end before the lane gets its first dragover.
function allowDrop(event) {
    if (!props.canDrop) return;
    event.preventDefault();
    isOver.value = true;
}

// dragleave also fires when the pointer moves onto a card inside the lane; ignore those.
function onDragLeave(event) {
    if (!event.currentTarget.contains(event.relatedTarget)) isOver.value = false;
}

function onDrop() {
    isOver.value = false;
    emit('drop');
}
</script>

<template>
    <section
        :id="`stage-${stage.key}`"
        class="lane w-64 shrink-0 snap-start lg:w-auto lg:min-w-38 lg:flex-1"
        :class="{ allowed: canDrop, over: canDrop && isOver, refused: dragging && !canDrop }"
        :aria-label="t('deals.lane', { stage: label('stages', stage.key), deals: t('deals.count', { n: stage.count }) })"
        @dragenter="allowDrop"
        @dragover="allowDrop"
        @dragleave="onDragLeave"
        @drop.prevent="onDrop"
    >
        <header class="px-1 pb-2">
            <h2 class="flex items-baseline justify-between gap-2 font-semibold">
                {{ label('stages', stage.key) }}
                <span class="font-normal text-soft tabular-nums">{{ stage.count }}</span>
            </h2>
            <p class="flex flex-wrap justify-between gap-x-2 text-sm text-soft">
                <span class="tabular-nums">{{ money(stage.total_value) }}</span>
                <span>{{ isClosed ? t('deals.last30') : t('deals.likely', { percent: percent(stage.probability) }) }}</span>
            </p>
        </header>
        <!-- pt-1: room for a card that lifts on hover or lands from above -->
        <div class="cards flex min-h-24 flex-1 flex-col gap-2 overflow-y-auto pt-1">
            <!-- A moved card lands on top, so that is where the drop hint appears. -->
            <p v-if="canDrop && isOver" class="hatch grid place-items-center p-3 text-center"><span class="hatch-label">{{ t('deals.drop') }}</span></p>
            <slot />
            <p v-if="!stage.deals.length && !(canDrop && isOver)" class="hatch grid min-h-32 flex-1 place-items-center p-3 text-center">
                <span class="hatch-label">{{ isClosed ? t('deals.laneEmptyClosed') : t('deals.laneEmpty') }}</span>
            </p>
        </div>
    </section>
</template>

<style scoped>
.cards { scrollbar-width: thin; scrollbar-color: var(--soft) transparent; }
.lane { display: flex; flex-direction: column; padding: .6rem .5rem; background: color-mix(in srgb, var(--line) 40%, transparent); outline: 2px dashed transparent; outline-offset: -2px; transition: background .15s, opacity .15s; }
.lane.allowed { outline-color: color-mix(in srgb, var(--act) 45%, transparent); }
.lane.over { outline-color: var(--act); background: color-mix(in srgb, var(--act) 20%, transparent); --h: var(--act); }
.lane.refused { opacity: .6; }
.lane:target, .lane.focused { outline-color: var(--p); }
</style>
