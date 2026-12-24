<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, query } from '../api';
import { auth } from '../auth';
import { daysFromNow, isolate, money, percent, toDateInput } from '../format';
import { t } from '../kit/i18n';
import PieceBar from '../kit/PieceBar.vue';
import RecordPicker from '../kit/RecordPicker.vue';
import { land } from '../landed';
import { fromCents, lineTotal, quoteTotals } from '../money';
import { toast } from '../toast';
import { useForm } from '../composables/useForm';
import DetailSkeleton from '../components/DetailSkeleton.vue';
import FormField from '../components/FormField.vue';
import LoadError from '../components/LoadError.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import QuoteTotals from '../components/QuoteTotals.vue';

/**
 * Create a quote (/quotes/new?deal=5, or without a deal: then you choose one), start one from
 * an older quote (/quotes/new?copy=5) or edit a draft (/quotes/5/edit).
 */
const props = defineProps({ id: String, dealId: String, copyOf: String });
const router = useRouter();

const loading = ref(true);
const loadError = ref(null);
const number = ref(''); // of the quote being edited
const dealTitle = ref('');
const formElement = ref(null);
const pickedProduct = ref('');

let nextKey = 1;
// Each row gets its own key so Vue keeps the right inputs when a row in the middle is removed.
const newItem = (item = {}) => ({ key: nextKey++, description: item.description ?? '', quantity: item.quantity ?? 1, unit_price: item.unit_price ?? '' });

const form = useForm({ deal_id: '', items: [], discount_percent: '0', tax_percent: '0', valid_until: '', notes: '' });

async function load() {
    loading.value = true;
    loadError.value = null;
    try {
        if (props.id) await loadQuote();
        else if (props.copyOf) await copyQuote();
        else await prepareNewQuote();
    } catch (e) {
        loadError.value = e;
    } finally {
        loading.value = false;
    }
    await nextTick();
    formElement.value?.querySelector('select, input')?.focus();
}

async function loadQuote() {
    const quote = (await api.get(`/quotes/${props.id}`)).data;
    if (!quote.can.update) {
        toast.error(t('quotes.onlyDrafts'));
        router.replace(`/quotes/${props.id}`);
        return;
    }
    number.value = quote.number;
    dealTitle.value = `${quote.deal.title} · ${quote.company.name}`;
    form.reset({
        deal_id: quote.deal.id,
        items: quote.items.map(newItem),
        discount_percent: quote.discount_percent,
        tax_percent: quote.tax_percent,
        valid_until: quote.valid_until ?? '',
        notes: quote.notes ?? '',
    });
}

/** Everything but the deal and the dates: the copy may be for another client, so the deal is chosen again. */
async function copyQuote() {
    const quote = (await api.get(`/quotes/${props.copyOf}`)).data;
    form.reset({
        items: quote.items.map(newItem),
        discount_percent: quote.discount_percent,
        tax_percent: quote.tax_percent,
        valid_until: toDateInput(daysFromNow(30)),
        notes: quote.notes ?? '',
    });
}

async function prepareNewQuote() {
    form.reset({ deal_id: props.dealId ?? '', items: [newItem()], valid_until: toDateInput(daysFromNow(30)) });
    if (props.dealId) {
        const deal = (await api.get(`/deals/${props.dealId}`)).data;
        dealTitle.value = `${deal.title} · ${deal.company.name}`;
    }
}

/** The deal field, when the quote was not started from a deal. */
async function findDeals(term) {
    const { data } = await api.get(`/deals${query({ search: term, open: true })}`);
    return data.map((deal) => ({ value: deal.id, label: deal.title, hint: deal.company.name }));
}

onMounted(load);

const totals = computed(() => quoteTotals(form.fields.items, form.fields.discount_percent, form.fields.tax_percent));
const aboveLimit = computed(() => Number(form.fields.discount_percent) > Number(auth.user.discount_limit));
const limitUsed = computed(() => (Number(form.fields.discount_percent) / Number(auth.user.discount_limit)) * 100);

const itemLabel = (index, field) => t('quotes.item', { index: index + 1, field: t(`fields.${field}`) });

async function addItem() {
    form.fields.items.push(newItem());
    await nextTick();
    formElement.value.querySelector('li:last-child input').focus(); // ready to type the next line
}

/** The field for picking a product: every choice adds a line, or fills the last one while it is still empty. */
async function findProducts(term) {
    const { data } = await api.get(`/products${query({ search: term })}`);
    return data.map((product) => ({ value: product.id, label: product.name, hint: money(product.unit_price), product }));
}

async function addProduct({ product }) {
    const item = newItem({ description: product.name, unit_price: product.unit_price });
    const last = form.fields.items.at(-1);
    if (last && !last.description && !last.unit_price) form.fields.items.pop();
    form.fields.items.push(item);
    await nextTick();
    pickedProduct.value = ''; // the field is empty again, ready for the next product
}

function removeItem(index) {
    form.fields.items.splice(index, 1);
    form.errors = {}; // messages are tied to row numbers ("items.2.quantity"), which just shifted
}

async function save() {
    let saved;
    const ok = await form.submit(async ({ deal_id, ...data }) => {
        data.items = data.items.map(({ key, ...item }) => item); // the key is ours, not the API's
        saved = (await (props.id ? api.put(`/quotes/${props.id}`, data) : api.post('/quotes', { deal_id, ...data }))).data;
    });
    if (!ok) return;
    land('quotes', saved.id);
    toast.success(t('quotes.saved', { number: isolate(saved.number) }));
    router.push(`/quotes/${saved.id}`);
}
</script>

<template>
    <LoadError v-if="loadError" :error="loadError" :what="id ? 'quote' : 'deal'" @retry="load">
        <RouterLink to="/quotes" class="btn">{{ t('quotes.back') }}</RouterLink>
    </LoadError>
    <DetailSkeleton v-else-if="loading" />
    <form v-else ref="formElement" @submit.prevent="save">
        <PageHeader :title="id ? t('quotes.editTitle', { number: isolate(number) }) : t('quotes.new')" :subtitle="dealTitle" />

        <div class="grid items-start gap-1 lg:grid-cols-3">
            <div class="min-w-0 space-y-1 lg:col-span-2">
                <Panel v-if="!id && !dealId">
                    <FormField :label="t('fields.deal')" name="deal_id" :errors="form.errors">
                        <RecordPicker v-model="form.fields.deal_id" :search="findDeals" :placeholder="t('quotes.chooseDeal')" required />
                    </FormField>
                </Panel>

                <Panel :title="t('quotes.items')">
                    <!-- On narrow screens the description takes its own line above the numbers; from xl on, an item is one line. -->
                    <div class="mb-1 hidden grid-cols-[1fr_5rem_8rem_7rem_2rem] gap-2 text-sm text-soft xl:grid" aria-hidden="true">
                        <span>{{ t('fields.description') }}</span><span>{{ t('fields.quantity') }}</span><span>{{ t('fields.unitPrice') }}</span><span class="text-end">{{ t('fields.total') }}</span>
                    </div>
                    <ul class="space-y-4 xl:space-y-2">
                        <li v-for="(item, index) in form.fields.items" :key="item.key" class="grid grid-cols-[4.5rem_1fr_6rem_2rem] items-start gap-2 xl:grid-cols-[1fr_5rem_8rem_7rem_2rem]">
                            <FormField :name="`items.${index}.description`" :errors="form.errors" class="col-span-full xl:col-span-1">
                                <span class="mb-1 block text-sm text-soft xl:hidden">{{ t('fields.description') }}</span>
                                <input v-model="item.description" class="input" maxlength="255" :aria-label="itemLabel(index, 'description')" required />
                            </FormField>
                            <FormField :name="`items.${index}.quantity`" :errors="form.errors">
                                <span class="mb-1 block text-sm text-soft xl:hidden">{{ t('fields.quantity') }}</span>
                                <input v-model="item.quantity" type="number" min="1" step="1" class="input" :aria-label="itemLabel(index, 'quantity')" required />
                            </FormField>
                            <FormField :name="`items.${index}.unit_price`" :errors="form.errors">
                                <span class="mb-1 block text-sm text-soft xl:hidden">{{ t('fields.unitPrice') }}</span>
                                <input v-model="item.unit_price" type="number" min="0" step="0.01" class="input" placeholder="0.00" :aria-label="itemLabel(index, 'unitPrice')" required />
                            </FormField>
                            <p class="min-w-0 text-end tabular-nums">
                                <span class="mb-1 block text-sm text-soft xl:hidden">{{ t('fields.total') }}</span>
                                <span class="block truncate py-2">{{ money(fromCents(lineTotal(item))) }}</span>
                            </p>
                            <button
                                type="button"
                                class="row-action-danger mt-6 text-xl! leading-7 disabled:invisible xl:mt-0.5"
                                :aria-label="t('quotes.removeItem', { index: index + 1 })"
                                :disabled="form.fields.items.length === 1"
                                @click="removeItem(index)"
                            >
                                &times;
                            </button>
                        </li>
                    </ul>
                    <p v-if="form.errors.items" class="mt-2 text-sm text-danger" role="alert">{{ form.errors.items[0] }}</p>
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <RecordPicker v-model="pickedProduct" :search="findProducts" :placeholder="t('quotes.addProduct')" :aria-label="t('quotes.addProduct')" class="w-72!" @choose="addProduct" />
                        <button type="button" class="btn-secondary btn-small" @click="addItem">{{ t('quotes.addItem') }}</button>
                    </div>
                </Panel>

                <Panel>
                    <FormField :label="t('fields.notes')" name="notes" :errors="form.errors" optional :hint="t('quotes.notesHint')">
                        <textarea v-model="form.fields.notes" rows="3" class="input"></textarea>
                    </FormField>
                </Panel>
            </div>

            <Panel :title="t('quotes.terms')">
                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-3">
                        <FormField :label="t('quotes.discountPercent')" name="discount_percent" :errors="form.errors">
                            <input v-model="form.fields.discount_percent" type="number" min="0" max="100" step="0.01" class="input" />
                        </FormField>
                        <FormField :label="t('quotes.taxPercent')" name="tax_percent" :errors="form.errors">
                            <input v-model="form.fields.tax_percent" type="number" min="0" max="100" step="0.01" class="input" />
                        </FormField>
                    </div>
                    <!-- How much of your discount limit this quote uses; the hatch is what you may still give. -->
                    <div role="status">
                        <PieceBar :percent="limitUsed" :color="aboveLimit ? 'var(--warn)' : undefined" :label="t('quotes.limitUsed', { used: percent(form.fields.discount_percent || 0), limit: percent(auth.user.discount_limit) })" />
                        <p class="mt-1 text-sm" :class="aboveLimit ? 'font-semibold' : 'text-soft'">{{ t(aboveLimit ? 'quotes.aboveLimit' : 'quotes.withinLimit', { limit: percent(auth.user.discount_limit) }) }}</p>
                    </div>
                    <FormField :label="t('fields.validUntil')" name="valid_until" :errors="form.errors" optional>
                        <input v-model="form.fields.valid_until" type="date" class="input" />
                    </FormField>
                    <QuoteTotals :totals="totals" class="max-w-none!" />
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn-secondary" @click="router.back()">{{ t('common.cancel') }}</button>
                        <button class="btn" :disabled="form.saving">{{ form.saving ? t('common.saving') : t('quotes.saveDraft') }}</button>
                    </div>
                </div>
            </Panel>
        </div>
    </form>
</template>
