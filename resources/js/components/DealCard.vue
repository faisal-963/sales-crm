<script setup>
import { computed, ref } from 'vue';
import { allowedStages, isClosed } from '../deals';
import { date, isolate, money } from '../format';
import { t } from '../kit/i18n';
import { label } from '../labels';
import { isLanded } from '../landed';
import Badge from './Badge.vue';

/**
 * One deal on the board. Click anywhere opens it; it can be dragged, or moved with the "Move to…" list,
 * which also works with a keyboard and on phones, where native drag and drop does not exist.
 */
const props = defineProps({ deal: { type: Object, required: true }, showOwner: Boolean, busy: Boolean });
const emit = defineEmits(['move', 'dragstart', 'dragend']);

const targets = computed(() => allowedStages(props.deal));
const dragging = ref(false);

function chooseStage(event) {
    const stage = event.target.value;
    event.target.value = ''; // back to "Move to…": the list is a menu, not a field
    emit('move', stage);
}

function startDrag(event) {
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', props.deal.title); // Firefox only starts a drag that carries data
    // One frame later: the browser first takes its picture of the card for the pointer, at full strength.
    requestAnimationFrame(() => {
        dragging.value = true;
        emit('dragstart');
    });
}

function endDrag() {
    dragging.value = false;
    emit('dragend');
}
</script>

<template>
    <article
        class="deal"
        :class="{ land: isLanded('deals', deal.id), dragging, 'opacity-60': busy, movable: targets.length, late: deal.is_overdue, over: isClosed(deal) && deal.stage === 'lost' }"
        :draggable="targets.length > 0 && !busy"
        @dragstart="startDrag"
        @dragend="endDrag"
    >
        <h3 class="leading-snug font-semibold">
            <!-- after:inset-0 stretches the link over the whole card. draggable=false so the card is dragged, not the link. -->
            <RouterLink :to="`/deals/${deal.id}`" draggable="false" class="after:absolute after:inset-0"><bdi>{{ deal.title }}</bdi></RouterLink>
        </h3>
        <p class="own-direction clip text-sm text-soft">{{ deal.company.name }}</p>
        <p class="mt-1 font-semibold tabular-nums">{{ money(deal.value) }}</p>

        <p class="text-sm text-soft">
            <Badge v-if="deal.is_overdue" tone="danger" class="me-1">{{ t('common.overdue') }}</Badge>
            <template v-if="isClosed(deal)">{{ t('deals.closed', { date: date(deal.closed_at) }) }}</template>
            <template v-else-if="deal.expected_close_date">{{ t('deals.expected', { date: date(deal.expected_close_date) }) }}</template>
            <template v-else>{{ t('deals.noDate') }}</template>
        </p>
        <p v-if="deal.stage === 'lost' && deal.lost_reason" class="line-clamp-2 text-sm"><bdi>{{ deal.lost_reason }}</bdi></p>
        <p v-if="showOwner" class="own-direction clip text-sm text-soft">{{ deal.owner.name }}</p>

        <!-- z-10 lifts the list above the stretched link -->
        <select
            v-if="targets.length"
            class="relative z-10 mt-1.5 w-full rounded-md bg-paper px-1.5 py-0.5 text-sm"
            :aria-label="t('deals.moveLabel', { title: isolate(deal.title) })"
            :disabled="busy"
            @change="chooseStage"
        >
            <option value="">{{ t('deals.moveTo') }}</option>
            <option v-for="stage in targets" :key="stage" :value="stage">{{ label('stages', stage) }}</option>
        </select>
    </article>
</template>

<style scoped>
.deal { position: relative; padding: .55rem .7rem .65rem; background: var(--panel); border-block-start: 4px solid var(--p); transition: transform .18s, box-shadow .18s, opacity .18s; }
.deal.late { border-color: var(--danger); }
.deal.over { border-color: var(--soft); }
.deal.movable { cursor: grab; }
.deal:hover { transform: translateY(-2px); box-shadow: 0 8px 18px -10px color-mix(in srgb, var(--ink) 55%, transparent); }
.deal.dragging { opacity: .4; }
</style>
