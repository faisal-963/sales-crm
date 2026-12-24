<script setup>
import { computed, ref, watch, watchEffect } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { activityCounts, clearActivityCounts, refreshActivityCounts } from './activityCounts';
import { api, query } from './api';
import { auth } from './auth';
import AppShell from './kit/AppShell.vue';
import { t } from './kit/i18n';
import QuickFinder from './kit/QuickFinder.vue';
import { label } from './labels';
import ToastHost from './components/ToastHost.vue';

const router = useRouter();
const route = useRoute();
const finder = ref(null);

// Computed, so the menu follows the language and the overdue count. The role decides who sees "Management".
const sections = computed(() => {
    const link = (to, text, badge) => ({ to, label: text, badge, current: route.meta.menu === to });
    const main = [
        link('/', t('nav.home')),
        link('/pipeline', t('nav.pipeline')),
        link('/companies', t('nav.companies')),
        link('/contacts', t('nav.contacts')),
        link('/quotes', t('nav.quotes')),
        link('/products', t('nav.products')),
        link('/activities', t('nav.activities'), activityCounts.overdue),
        link('/targets', t('nav.targets')),
        link('/reports', t('nav.reports')),
    ];
    const management = [];
    if (auth.leadsTeam) management.push(link('/team', t('nav.team')));
    if (auth.can('manage_users')) management.push(link('/users', t('nav.users')));
    if (auth.can('customize')) management.push(link('/customize', t('nav.customize')));

    return [{ links: main }, ...(management.length ? [{ heading: t('nav.management'), links: management }] : [])];
});

/** What Ctrl+K offers before and while typing: the "New …" dialogs (see useNewForm.js) and every page of the menu. */
const commands = computed(() => {
    const go = (text, to, hint) => ({ label: text, hint, run: () => router.push(to) });
    const actions = [
        go(t('deals.new'), '/pipeline?new=1', t('kinds.action')),
        go(t('activities.new'), '/activities?new=1', t('kinds.action')),
        go(t('quotes.new'), '/quotes/new', t('kinds.action')),
        go(t('companies.new'), '/companies?new=1', t('kinds.action')),
        go(t('contacts.new'), '/contacts?new=1', t('kinds.action')),
    ];
    if (auth.can('customize')) actions.push(go(t('products.new'), '/products?new=1', t('kinds.action')));
    if (auth.can('manage_users')) actions.push(go(t('users.new'), '/users?new=1', t('kinds.action')));
    const pages = sections.value.flatMap((section) => section.links).map((link) => go(link.label, link.to, t('kinds.page')));

    return [...actions, ...pages, { label: t('nav.signOut'), hint: t('kinds.action'), run: logout }];
});

/** Companies, deals and quotes matching the term. One list failing must not hide the others. */
async function search(term) {
    const find = async (path, kind, text) => {
        const { data } = await api.get(`${path}${query({ search: term })}`);
        return data.slice(0, 4).map((row) => ({ label: text(row), hint: t(`kinds.${kind}`), run: () => router.push(`${path}/${row.id}`) }));
    };
    const lists = await Promise.allSettled([
        find('/companies', 'company', (company) => company.name),
        find('/deals', 'deal', (deal) => `${deal.title} · ${deal.company.name}`),
        find('/quotes', 'quote', (quote) => `${quote.number} · ${quote.company.name}`),
    ]);
    return lists.flatMap((list) => list.value ?? []);
}

watchEffect(() => {
    if (route.meta.title) document.title = `${t(route.meta.title)} · ${t('app.name')}`;
});

// The overdue badge: refreshed on every page change (deals and companies change it too), cleared on sign-out.
watch(
    [() => route.path, () => auth.user],
    () => (auth.user ? refreshActivityCounts() : clearActivityCounts()),
    { immediate: true },
);

async function logout() {
    await api.post('/logout').catch(() => {}); // sign out here even if the server cannot be reached
    auth.setToken(null);
    router.push({ name: 'login' });
}
</script>

<template>
    <!-- The menu layout needs a user, the bare one is for the login page. In between (just signed out, not at /login yet) nothing is drawn. -->
    <template v-if="auth.user && !route.meta.guest">
        <AppShell :name="t('app.name')" :sections="sections" @find="finder.open()">
            <template #account>
                <div class="border-t border-line px-2.5 pt-3">
                    <p class="font-semibold"><bdi>{{ auth.user.name }}</bdi></p>
                    <p class="flex flex-wrap items-center justify-between gap-2 text-sm text-soft">
                        {{ label('roles', auth.user.role) }}
                        <button type="button" class="link" @click="logout">{{ t('nav.signOut') }}</button>
                    </p>
                </div>
            </template>
            <RouterView />
        </AppShell>
        <!-- Outside #app, because an open dialog makes everything in #app inert (see Modal.vue). -->
        <Teleport to="body"><QuickFinder ref="finder" :commands="commands" :search="search" /></Teleport>
    </template>
    <RouterView v-else-if="route.meta.guest" />
    <ToastHost />
</template>
