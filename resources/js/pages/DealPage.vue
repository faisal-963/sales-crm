<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '../api';
import { auth } from '../auth';
import { isClosed, isClosedStage, reopenStage } from '../deals';
import { date, dateTime, isolate, money, percent } from '../format';
import { t } from '../kit/i18n';
import PieceStats from '../kit/PieceStats.vue';
import { label } from '../labels';
import { withCurrency } from '../setup';
import { toast } from '../toast';
import { useResource } from '../composables/useResource';
import ActivityFormModal from '../components/ActivityFormModal.vue';
import ActivityList from '../components/ActivityList.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import CustomFacts from '../components/CustomFacts.vue';
import DealFormModal from '../components/DealFormModal.vue';
import DetailSkeleton from '../components/DetailSkeleton.vue';
import EmptyState from '../components/EmptyState.vue';
import Fact from '../components/Fact.vue';
import LoadError from '../components/LoadError.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import QuoteRow from '../components/QuoteRow.vue';
import StageStepper from '../components/StageStepper.vue';
import StatusBadge from '../components/StatusBadge.vue';
import TextPromptModal from '../components/TextPromptModal.vue';

const props = defineProps({ id: String });
const router = useRouter();

const resource = useResource(() => `/deals/${props.id}`);
const deal = computed(() => resource.data);

const dialog = ref(''); // the open dialog: 'edit', 'delete', 'won', 'lost' or 'activity'
const moving = ref(false);

const stats = computed(() => {
    const d = deal.value;
    const closes = isClosed(d)
        ? { label: t('deals.closedOn'), value: date(d.closed_at) }
        : { label: t('deals.expectedClose'), value: date(d.expected_close_date), note: d.is_overdue ? t('common.overdue') : undefined, danger: d.is_overdue };
    return [
        { label: withCurrency(t('fields.value')), value: money(d.value) },
        { label: t('deals.weighted'), value: money(d.weighted_value), note: t('deals.weightedNote', { percent: percent(d.probability) }) },
        closes,
    ];
});

const postMove = (data) => api.post(`/deals/${props.id}/move`, data);

/** Won closes the deal and lost needs a reason, so both ask first. The other stages move at once. */
async function move(stage) {
    if (isClosedStage(stage)) {
        dialog.value = stage;
        return;
    }
    moving.value = true;
    try {
        await postMove({ stage });
        moved(stage);
    } catch (e) {
        toast.error(e.message);
        resource.load(); // someone else may have moved it: show where it really is
    } finally {
        moving.value = false;
    }
}

function moved(stage) {
    toast.success(t('deals.moved', { title: isolate(deal.value.title), stage: label('stages', stage) }));
    resource.load(); // brings the new history entry too
}

function deleted() {
    toast.success(t('deals.deleted'));
    router.push('/pipeline');
}
</script>

<template>
    <LoadError v-if="resource.error" :error="resource.error" what="deal" @retry="resource.load">
        <RouterLink to="/pipeline" class="btn">{{ t('deals.back') }}</RouterLink>
    </LoadError>
    <DetailSkeleton v-else-if="!deal" />
    <template v-else>
        <p class="mb-1">
            <RouterLink :to="`/companies/${deal.company.id}`" class="link"><bdi>{{ deal.company.name }}</bdi></RouterLink>
        </p>
        <PageHeader :title="deal.title">
            <div class="flex flex-wrap gap-2">
                <template v-if="!isClosed(deal)">
                    <button class="btn-secondary btn-delete" @click="dialog = 'delete'">{{ t('common.delete') }}</button>
                    <button class="btn-secondary" @click="dialog = 'edit'">{{ t('common.edit') }}</button>
                    <button class="btn-secondary" @click="move('lost')">{{ t('deals.markLost') }}</button>
                    <button class="btn" @click="move('won')">{{ t('deals.markWon') }}</button>
                </template>
                <button v-else-if="auth.leadsTeam" class="btn" :disabled="moving" @click="move(reopenStage())">{{ t('deals.reopen') }}</button>
            </div>
        </PageHeader>

        <PieceStats :stats="stats" />

        <div class="mt-4 grid items-start gap-1 lg:grid-cols-3">
            <div class="min-w-0 space-y-1 lg:col-span-2">
                <Panel>
                    <StageStepper :deal="deal" :disabled="moving" @move="move" />
                    <p v-if="deal.stage === 'lost'" class="notice mt-4"><span class="font-semibold">{{ t('deals.lostBecause') }}</span> <bdi>{{ deal.lost_reason }}</bdi></p>
                    <dl class="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-3">
                        <Fact :label="t('fields.contact')" :value="deal.contact?.name" />
                        <Fact :label="t('fields.owner')" :value="deal.owner.name" />
                        <Fact :label="t('fields.created')" :value="date(deal.created_at)" />
                        <CustomFacts entity="deal" :record="deal" />
                    </dl>
                    <p v-if="isClosed(deal)" class="mt-4 text-sm text-soft">{{ t(auth.leadsTeam ? 'deals.lockedNote' : 'deals.lockedNoteRep') }}</p>
                </Panel>

                <Panel :title="t('deals.quotes')">
                    <template #actions>
                        <RouterLink v-if="!isClosed(deal)" :to="{ path: '/quotes/new', query: { deal: deal.id } }" class="btn-secondary btn-small">{{ t('quotes.new') }}</RouterLink>
                    </template>
                    <EmptyState v-if="!deal.quotes.length" :title="t('deals.noQuotes')" />
                    <div v-else class="table-scroll">
                        <table class="data-table">
                            <thead><tr><th>{{ t('fields.number') }}</th><th>{{ t('fields.status') }}</th><th class="num">{{ t('fields.discount') }}</th><th class="num">{{ t('fields.total') }}</th><th>{{ t('fields.validUntil') }}</th></tr></thead>
                            <tbody><QuoteRow v-for="quote in deal.quotes" :key="quote.id" :quote="quote" /></tbody>
                        </table>
                    </div>
                </Panel>

                <Panel :title="t('nav.activities')">
                    <template #actions>
                        <button class="btn-secondary btn-small" @click="dialog = 'activity'">{{ t('activities.add') }}</button>
                    </template>
                    <EmptyState v-if="!deal.activities.length" :title="isClosed(deal) ? t('deals.noActivities') : t('deals.plan')" />
                    <ActivityList v-else :activities="deal.activities" @changed="resource.load" />
                </Panel>
            </div>

            <Panel :title="t('deals.history')">
                <!-- Each move is a piece of one upright bar -->
                <ol class="space-y-1">
                    <li v-for="(entry, index) in deal.history" :key="index" class="border-s-[6px] border-piece ps-3 pb-2">
                        <p class="flex flex-wrap items-center gap-1.5">
                            <template v-if="entry.from">
                                <StatusBadge of="stages" :value="entry.from" />
                                <span class="inline-block text-soft rtl:-scale-x-100" role="img" :aria-label="t('deals.to')">→</span>
                            </template>
                            <span v-else>{{ t('deals.createdIn') }}</span>
                            <StatusBadge of="stages" :value="entry.to" />
                        </p>
                        <p class="mt-0.5 text-sm text-soft"><template v-if="entry.user"><bdi>{{ entry.user.name }}</bdi> · </template>{{ dateTime(entry.at) }}</p>
                    </li>
                </ol>
            </Panel>
        </div>

        <DealFormModal :open="dialog === 'edit'" :deal="deal" @close="dialog = ''" @saved="resource.load" />
        <ActivityFormModal :open="dialog === 'activity'" :company="deal.company" :deal="deal" @close="dialog = ''" @saved="resource.load" />
        <TextPromptModal
            :open="dialog === 'lost'"
            :title="t('deals.markLost')"
            :label="t('deals.whyLost')"
            name="lost_reason"
            :suggestions="['price', 'competitor', 'postponed', 'silent', 'fit'].map((reason) => t(`deals.lostReasons.${reason}`))"
            :confirm-label="t('deals.markLost')"
            :action="(reason) => postMove({ stage: 'lost', lost_reason: reason })"
            @close="dialog = ''"
            @done="moved('lost')"
        />
        <ConfirmDialog
            :open="dialog === 'won'"
            :title="t('deals.wonTitle')"
            :message="t(auth.leadsTeam ? 'deals.wonText' : 'deals.wonTextRep', { value: money(deal.value) })"
            :confirm-label="t('deals.markWon')"
            :danger="false"
            :action="() => postMove({ stage: 'won' })"
            @close="dialog = ''"
            @done="moved('won')"
        />
        <ConfirmDialog
            :open="dialog === 'delete'"
            :title="t('deals.deleteTitle')"
            :message="t('deals.deleteText', { title: isolate(deal.title) })"
            :action="() => api.del(`/deals/${deal.id}`)"
            @close="dialog = ''"
            @done="deleted"
        />
    </template>
</template>
