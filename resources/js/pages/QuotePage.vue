<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '../api';
import { auth } from '../auth';
import { date, dateTime, isolate, money, number, percent } from '../format';
import { t } from '../kit/i18n';
import { toast } from '../toast';
import { useResource } from '../composables/useResource';
import Badge from '../components/Badge.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import DetailSkeleton from '../components/DetailSkeleton.vue';
import Fact from '../components/Fact.vue';
import LoadError from '../components/LoadError.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import QuoteSteps from '../components/QuoteSteps.vue';
import QuoteTotals from '../components/QuoteTotals.vue';
import TextPromptModal from '../components/TextPromptModal.vue';

const props = defineProps({ id: String });
const router = useRouter();

const resource = useResource(() => `/quotes/${props.id}`);
const quote = computed(() => resource.data);

const dialog = ref(''); // the open dialog: 'accept', 'decline', 'reject' or 'delete'
const busy = ref(false); // an action or the PDF download is running

const post = (action, data) => api.post(`/quotes/${props.id}/${action}`, data);

const needsApproval = computed(() => Number(quote.value.discount_percent) > Number(auth.user.discount_limit));

/** "22 Dec 2026, 14:05, Mona" */
const by = (at, user) => (user ? t('quotes.at', { date: dateTime(at), name: isolate(user.name) }) : dateTime(at));

// Reload instead of guessing: a new status also changes what `can` allows.
function done(action) {
    toast.success(t(`quotes.done.${action}`));
    resource.load();
}

/** Runs an action that needs no dialog. */
async function run(action) {
    busy.value = true;
    try {
        await post(action);
        done(action);
    } catch (e) {
        toast.error(e.message);
        resource.load(); // e.g. 409: someone else already handled it, so show the real status and buttons
    } finally {
        busy.value = false;
    }
}

async function downloadPdf() {
    busy.value = true;
    try {
        await api.download(`/quotes/${props.id}/pdf`, `${quote.value.number}.pdf`);
    } catch (e) {
        toast.error(e.message);
    } finally {
        busy.value = false;
    }
}

function deleted() {
    toast.success(t('quotes.deleted', { number: isolate(quote.value.number) }));
    router.push(`/deals/${quote.value.deal.id}`);
}
</script>

<template>
    <LoadError v-if="resource.error" :error="resource.error" what="quote" @retry="resource.load">
        <RouterLink to="/quotes" class="btn">{{ t('quotes.back') }}</RouterLink>
    </LoadError>
    <DetailSkeleton v-else-if="!quote" />
    <template v-else>
        <p class="mb-1">
            <RouterLink :to="`/companies/${quote.company.id}`" class="link"><bdi>{{ quote.company.name }}</bdi></RouterLink>
            <Badge v-if="quote.is_expired" tone="danger" class="ms-2">{{ t('quotes.expired') }}</Badge>
        </p>
        <PageHeader :title="quote.number" :subtitle="quote.deal.title">
            <!-- Which buttons appear is decided by the API (quote.can), never by status rules repeated here. -->
            <div class="flex flex-wrap gap-2">
                <button v-if="quote.can.delete" class="btn-secondary btn-delete" @click="dialog = 'delete'">{{ t('common.delete') }}</button>
                <RouterLink :to="`/quotes/new?copy=${quote.id}`" class="btn-secondary">{{ t('quotes.copy') }}</RouterLink>
                <button class="btn-secondary" :disabled="busy" @click="downloadPdf">{{ t('quotes.pdf') }}</button>
                <RouterLink v-if="quote.can.update" :to="`/quotes/${quote.id}/edit`" class="btn-secondary">{{ t('common.edit') }}</RouterLink>
                <button v-if="quote.can.submit" class="btn" :disabled="busy" @click="run('submit')">{{ needsApproval ? t('quotes.submitForApproval') : t('quotes.submit') }}</button>
                <template v-if="quote.can.approve">
                    <button class="btn-secondary" :disabled="busy" @click="dialog = 'reject'">{{ t('quotes.reject') }}</button>
                    <button class="btn" :disabled="busy" @click="run('approve')">{{ t('quotes.approve') }}</button>
                </template>
                <button v-if="quote.can.send" class="btn" :disabled="busy" @click="run('send')">{{ t('quotes.markSent') }}</button>
                <template v-if="quote.can.close">
                    <button class="btn-secondary" :disabled="busy" @click="dialog = 'decline'">{{ t('quotes.customerDeclined') }}</button>
                    <button class="btn" :disabled="busy" @click="dialog = 'accept'">{{ t('quotes.customerAccepted') }}</button>
                </template>
            </div>
        </PageHeader>

        <p v-if="quote.rejection_reason" class="notice mb-1"><span class="font-semibold">{{ t('quotes.sentBack') }}</span> <bdi>{{ quote.rejection_reason }}</bdi></p>
        <p v-else-if="quote.can.submit && needsApproval" class="notice mb-1">{{ t('quotes.needsApproval', { discount: percent(quote.discount_percent), limit: percent(auth.user.discount_limit) }) }}</p>
        <p v-else-if="quote.status === 'pending_approval'" class="notice mb-1">
            {{ t(quote.can.approve ? 'quotes.yourDecision' : 'quotes.waiting', { discount: percent(quote.discount_percent), name: isolate(quote.submitted_by?.name ?? '—') }) }}
        </p>

        <Panel class="mb-1"><QuoteSteps :status="quote.status" /></Panel>

        <div class="grid items-start gap-1 lg:grid-cols-3">
            <Panel :title="t('quotes.items')" class="lg:col-span-2">
                <div class="table-scroll">
                    <table class="data-table">
                        <thead><tr><th>{{ t('fields.description') }}</th><th class="num">{{ t('fields.quantity') }}</th><th class="num">{{ t('fields.unitPrice') }}</th><th class="num">{{ t('fields.total') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="item in quote.items" :key="item.id">
                                <td class="min-w-40 whitespace-normal!"><bdi>{{ item.description }}</bdi></td>
                                <td class="num">{{ number(item.quantity) }}</td>
                                <td class="num">{{ money(item.unit_price) }}</td>
                                <td class="num">{{ money(item.line_total) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <QuoteTotals :totals="quote" class="mt-4" />
                <div v-if="quote.notes" class="mt-6 border-t border-line pt-4">
                    <p class="text-sm text-soft">{{ t('fields.notes') }}</p>
                    <p class="own-direction whitespace-pre-line">{{ quote.notes }}</p>
                </div>
            </Panel>

            <Panel :title="t('quotes.details')">
                <dl class="grid grid-cols-2 gap-4 lg:grid-cols-1">
                    <Fact :label="t('fields.deal')"><RouterLink :to="`/deals/${quote.deal.id}`" class="link"><bdi>{{ quote.deal.title }}</bdi></RouterLink></Fact>
                    <Fact :label="t('fields.validUntil')" :value="date(quote.valid_until)" />
                    <Fact :label="t('fields.created')" :value="by(quote.created_at, quote.created_by)" />
                    <Fact v-if="quote.submitted_by" :label="t('quotes.submittedBy')" :value="quote.submitted_by.name" />
                    <Fact v-if="quote.approved_at" :label="t('quotes.approvedOn')" :value="by(quote.approved_at, quote.approved_by)" />
                    <Fact v-if="quote.sent_at" :label="t('quotes.sentOn')" :value="dateTime(quote.sent_at)" />
                </dl>
                <p v-if="quote.status !== 'draft'" class="mt-4 text-sm text-soft">{{ t('quotes.lockedNote') }}</p>
            </Panel>
        </div>

        <ConfirmDialog
            :open="dialog === 'accept'"
            :title="t('quotes.acceptTitle')"
            :message="t('quotes.acceptText', { deal: isolate(quote.deal.title), value: money(quote.net) })"
            :confirm-label="t('quotes.acceptConfirm')"
            :danger="false"
            :action="() => post('accept')"
            @close="dialog = ''"
            @done="done('accept')"
        />
        <ConfirmDialog
            :open="dialog === 'decline'"
            :title="t('quotes.declineTitle')"
            :message="t('quotes.declineText')"
            :confirm-label="t('quotes.declineConfirm')"
            :danger="false"
            :action="() => post('decline')"
            @close="dialog = ''"
            @done="done('decline')"
        />
        <ConfirmDialog
            :open="dialog === 'delete'"
            :title="t('quotes.deleteTitle')"
            :message="t('quotes.deleteText', { number: isolate(quote.number) })"
            :action="() => api.del(`/quotes/${quote.id}`)"
            @close="dialog = ''"
            @done="deleted"
        />
        <TextPromptModal
            :open="dialog === 'reject'"
            :title="t('quotes.rejectTitle')"
            :message="t('quotes.rejectText', { name: isolate((quote.submitted_by ?? quote.created_by).name) })"
            :label="t('quotes.whatToChange')"
            name="reason"
            :confirm-label="t('quotes.reject')"
            :action="(reason) => post('reject', { reason })"
            @close="dialog = ''"
            @done="done('reject')"
        />
    </template>
</template>
