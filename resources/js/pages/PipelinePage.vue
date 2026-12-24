<script setup>
import { nextTick, reactive, ref, watch } from 'vue';
import { api } from '../api';
import { auth } from '../auth';
import { allowedStages } from '../deals';
import { isolate } from '../format';
import { t } from '../kit/i18n';
import { codes, label } from '../labels';
import { land } from '../landed';
import { toast } from '../toast';
import { useBoard } from '../composables/useBoard';
import { useNewForm } from '../composables/useNewForm';
import BoardColumn from '../components/BoardColumn.vue';
import DealCard from '../components/DealCard.vue';
import DealFormModal from '../components/DealFormModal.vue';
import Hint from '../components/Hint.vue';
import LoadError from '../components/LoadError.vue';
import OwnerSelect from '../components/OwnerSelect.vue';
import PageHeader from '../components/PageHeader.vue';
import SearchInput from '../components/SearchInput.vue';
import Skeleton from '../components/Skeleton.vue';
import TextPromptModal from '../components/TextPromptModal.vue';

const props = defineProps({ stage: String }); // ?stage=won, from the figures on the home page: the lane to bring into view

const search = ref('');
const ownerId = ref('');
const board = useBoard(() => ({ search: search.value, owner_id: ownerId.value }));

const dragged = ref(null); // the deal being dragged, so the lanes know whether they may accept it
const losing = ref(null); // the deal waiting for its lost reason
const creating = useNewForm();

// A lane can hold hundreds of deals. Its count and total cover them all; the cards are drawn a part at a time.
const laneStep = 30;
const shown = reactive({}); // stage key → how many cards are drawn
const cardsOf = (column) => column.deals.slice(0, shown[column.key] ?? laneStep);
const hidden = (column) => column.deals.length - cardsOf(column).length;
const showMore = (column) => (shown[column.key] = cardsOf(column).length + laneStep);

watch(
    () => Boolean(board.stages),
    async (loaded) => {
        if (!loaded || !props.stage) return;
        await nextTick();
        document.getElementById(`stage-${props.stage}`)?.scrollIntoView({ inline: 'center', block: 'nearest' });
    },
);

// Both ways of moving a card (drop and "Move to…") end here.
function moveDeal(deal, stage) {
    dragged.value = null;
    // "Lost" needs a reason first, so the card stays where it is until the dialog is confirmed.
    if (stage === 'lost') losing.value = deal;
    else board.move(deal, stage);
}

async function markLost(reason) {
    const { data } = await api.post(`/deals/${losing.value.id}/move`, { stage: 'lost', lost_reason: reason });
    board.place(data);
    land('deals', data.id);
    toast.success(t('deals.moved', { title: isolate(data.title), stage: label('stages', 'lost') }));
}
</script>

<template>
    <PageHeader :title="t('deals.title')" :subtitle="t('deals.subtitle')">
        <button class="btn" @click="creating = true">{{ t('deals.new') }}</button>
    </PageHeader>
    <Hint id="board">{{ t('deals.hint') }}</Hint>

    <div class="mb-3 flex flex-wrap gap-2">
        <SearchInput v-model="search" :placeholder="t('deals.search')" :aria-label="t('deals.search')" class="max-w-xs" />
        <OwnerSelect v-if="auth.leadsTeam" v-model="ownerId" :placeholder="t('deals.allOwners')" class="max-w-52" />
    </div>

    <LoadError v-if="board.error" :error="board.error" what="pipeline" @retry="board.load" />
    <!-- The board scrolls sideways inside its own box; on large screens each lane also scrolls on its own. -->
    <div v-else class="pieces snap-x overflow-x-auto pb-3 transition-opacity sm:snap-none lg:h-[calc(100vh-15rem)] lg:min-h-96" :class="board.stages && board.loading ? 'opacity-60' : ''">
        <template v-if="!board.stages">
            <div v-for="column in codes('stages')" :key="column" class="w-64 shrink-0 space-y-2 bg-line/40 p-3 lg:w-auto lg:flex-1">
                <Skeleton class="mb-4 h-5 w-24 max-w-full" />
                <Skeleton v-for="card in 3" :key="card" class="h-28 w-full" />
            </div>
        </template>
        <template v-else>
            <BoardColumn
                v-for="column in board.stages"
                :key="column.key"
                :stage="column"
                :class="{ focused: column.key === stage }"
                :dragging="Boolean(dragged)"
                :can-drop="Boolean(dragged) && allowedStages(dragged).includes(column.key)"
                @drop="moveDeal(dragged, column.key)"
            >
                <DealCard
                    v-for="deal in cardsOf(column)"
                    :key="deal.id"
                    :deal="deal"
                    :show-owner="auth.leadsTeam"
                    :busy="board.movingId === deal.id"
                    @move="(target) => moveDeal(deal, target)"
                    @dragstart="dragged = deal"
                    @dragend="dragged = null"
                />
                <button v-if="hidden(column)" type="button" class="row-action shrink-0 py-2!" @click="showMore(column)">{{ t('deals.more', { n: Math.min(hidden(column), laneStep) }) }}</button>
            </BoardColumn>
        </template>
    </div>

    <TextPromptModal
        :open="Boolean(losing)"
        :title="t('deals.markLost')"
        :message="losing ? `${isolate(losing.title)} · ${isolate(losing.company.name)}` : ''"
        :label="t('deals.whyLost')"
        name="lost_reason"
        :suggestions="['price', 'competitor', 'postponed', 'silent', 'fit'].map((reason) => t(`deals.lostReasons.${reason}`))"
        :confirm-label="t('deals.markLost')"
        :action="markLost"
        @close="losing = null"
    />
    <DealFormModal :open="creating" @close="creating = false" @saved="board.load" />
</template>
