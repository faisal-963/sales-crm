<script setup>
import { computed, reactive, ref } from 'vue';
import { api } from '../api';
import { auth } from '../auth';
import LoadError from '../components/LoadError.vue';
import PageHeader from '../components/PageHeader.vue';
import Panel from '../components/Panel.vue';
import Skeleton from '../components/Skeleton.vue';
import { useForm } from '../composables/useForm';
import { useResource } from '../composables/useResource';
import { money, month as monthName, percent } from '../format';
import { t } from '../kit/i18n';
import { withCurrency } from '../setup';
import { toast } from '../toast';

/** What everybody should sell in a month and how far they are. Managers set the targets here. */
const now = new Date();
const monthOf = (day) => `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}`;
const month = ref(monthOf(now));
const report = useResource(() => `/targets?month=${month.value}`);

function go(step) {
    const [year, number] = month.value.split('-').map(Number);
    month.value = monthOf(new Date(year, number - 1 + step, 1));
    editing.value = false;
}

/** Compared with the days that are over: at half the month, half the target should be sold. */
function state({ percent }) {
    if (percent === null) return null;
    if (percent >= 100) return 'reached';
    return percent >= report.data.month_passed ? 'onTrack' : 'behind';
}
const colors = { reached: 'var(--act)', onTrack: 'var(--p)', behind: 'var(--c)' };

// ---- Setting the targets ----
const editing = ref(false);
const amounts = reactive({}); // user id → what is in the box
const form = useForm({});

const fill = (people) => people.forEach(({ user, target }) => (amounts[user.id] = target ?? ''));
function edit() {
    fill(report.data.people);
    editing.value = true;
}

/** Most months have the targets of the month before. */
async function copyLastMonth() {
    const [year, number] = month.value.split('-').map(Number);
    fill((await api.get(`/targets?month=${monthOf(new Date(year, number - 2, 1))}`)).data.people);
}

async function save() {
    const targets = report.data.people.map(({ user }) => ({ user_id: user.id, amount: String(amounts[user.id] ?? '').trim() || null }));
    if (!(await form.submit(() => api.put('/targets', { month: month.value, targets })))) return;
    editing.value = false;
    toast.success(t('targets.saved', { month: monthName(month.value) }));
    report.load();
}
const errorOf = (index) => form.errors[`targets.${index}.amount`]?.[0];

const rows = computed(() => report.data?.people ?? []);
</script>

<template>
    <PageHeader :title="t('nav.targets')" :subtitle="t(auth.leadsTeam ? 'targets.subtitleLead' : 'targets.subtitle')">
        <button v-if="auth.leadsTeam && report.data && !editing" class="btn" @click="edit">{{ t('targets.set') }}</button>
    </PageHeader>

    <Panel>
        <div class="mb-5 flex items-center gap-3">
            <button type="button" class="btn-secondary" :aria-label="t('pager.previous')" @click="go(-1)"><span class="inline-block rtl:-scale-x-100">‹</span></button>
            <h2 class="min-w-28 text-center text-lg font-semibold">{{ monthName(month) }}</h2>
            <button type="button" class="btn-secondary" :aria-label="t('pager.next')" @click="go(1)"><span class="inline-block rtl:-scale-x-100">›</span></button>
        </div>

        <LoadError v-if="report.error" :error="report.error" what="report" @retry="report.load" />
        <Skeleton v-else-if="!report.data" class="h-64" />

        <form v-else-if="editing" class="max-w-xl space-y-3" novalidate @submit.prevent="save">
            <div v-for="({ user }, i) in rows" :key="user.id">
                <label class="grid items-center gap-x-4 sm:grid-cols-[1fr_12rem]">
                    <span class="font-semibold"><bdi>{{ user.name }}</bdi></span>
                    <input v-model="amounts[user.id]" inputmode="decimal" class="input num" :placeholder="t('targets.none')" />
                </label>
                <p v-if="errorOf(i)" class="text-sm text-danger" role="alert">{{ errorOf(i) }}</p>
            </div>
            <div class="flex flex-wrap justify-end gap-2 pt-2">
                <button type="button" class="row-action me-auto" @click="copyLastMonth">{{ t('targets.copy') }}</button>
                <button type="button" class="btn-secondary" @click="editing = false">{{ t('common.cancel') }}</button>
                <button class="btn" :disabled="form.saving">{{ form.saving ? t('common.saving') : t('common.save') }}</button>
            </div>
        </form>

        <template v-else>
            <section v-if="rows.length > 1 && report.data.team.target" class="mb-6 bg-piece p-4 text-on-piece">
                <p class="opacity-90">{{ withCurrency(t('targets.team')) }}</p>
                <p class="text-3xl font-bold tabular-nums">{{ percent(report.data.team.percent) }}</p>
                <p>{{ money(report.data.team.won) }} {{ t('targets.of', { target: money(report.data.team.target) }) }}</p>
            </section>

            <ul class="space-y-5">
                <li v-for="row in rows" :key="row.user.id">
                    <p class="flex flex-wrap items-baseline justify-between gap-x-4">
                        <strong><bdi>{{ row.user.name }}</bdi></strong>
                        <span class="tabular-nums">
                            {{ money(row.won) }} <span class="text-soft">{{ row.target ? t('targets.of', { target: money(row.target) }) : t('targets.none') }}</span>
                        </span>
                    </p>
                    <div v-if="row.target" class="relative mt-1">
                        <div class="hatch h-6"><div class="h-full" :style="{ width: `${Math.min(row.percent, 100)}%`, background: colors[state(row)] }"></div></div>
                        <!-- where the month is now -->
                        <i v-if="report.data.month_passed > 0 && report.data.month_passed < 100" class="absolute -inset-y-1 w-0.5 bg-ink" :style="{ insetInlineStart: `${report.data.month_passed}%` }" aria-hidden="true"></i>
                    </div>
                    <p v-if="row.target" class="mt-1 text-sm"><strong>{{ percent(row.percent) }}</strong> · {{ t(`targets.${state(row)}`) }}</p>
                </li>
            </ul>
            <p v-if="report.data.month_passed > 0 && report.data.month_passed < 100" class="mt-6 text-sm text-soft">{{ t('targets.paceHint', { percent: percent(report.data.month_passed) }) }}</p>
        </template>
    </Panel>
</template>
