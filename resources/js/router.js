import { createRouter, createWebHistory } from 'vue-router';
import { api } from './api';
import { auth } from './auth';
import { REPORTS } from './reportTabs';
import { loadSetup } from './setup';
import { toast } from './toast';
import ActivitiesPage from './pages/ActivitiesPage.vue';
import CompaniesPage from './pages/CompaniesPage.vue';
import CompanyPage from './pages/CompanyPage.vue';
import ContactsPage from './pages/ContactsPage.vue';
import CustomizePage from './pages/CustomizePage.vue';
import DashboardPage from './pages/DashboardPage.vue';
import DealPage from './pages/DealPage.vue';
import ForbiddenPage from './pages/ForbiddenPage.vue';
import LoginPage from './pages/LoginPage.vue';
import PipelinePage from './pages/PipelinePage.vue';
import ProductsPage from './pages/ProductsPage.vue';
import QuoteEditorPage from './pages/QuoteEditorPage.vue';
import QuotePage from './pages/QuotePage.vue';
import QuotesPage from './pages/QuotesPage.vue';
import ReportsPage from './pages/ReportsPage.vue';
import TargetsPage from './pages/TargetsPage.vue';
import TeamPage from './pages/TeamPage.vue';
import UsersPage from './pages/UsersPage.vue';

const ACTIVITY_TABS = ['overdue', 'today', 'upcoming', 'done'];
const CUSTOMIZE_TABS = ['templates', 'stages', 'types', 'fields', 'business'];

/**
 * `props` hands URL parts to the page as props, so pages do not read the route themselves.
 * meta.title: the text key of the browser tab, translated in App.vue. meta.menu: the sidebar link to highlight. meta.allowed: who may open the page.
 */
const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/login', name: 'login', component: LoginPage, meta: { guest: true, title: 'titles.login' } },
        { path: '/', component: DashboardPage, meta: { title: 'nav.home', menu: '/' } },
        { path: '/pipeline', component: PipelinePage, props: (route) => ({ stage: route.query.stage }), meta: { title: 'nav.pipeline', menu: '/pipeline' } },
        { path: '/deals/:id(\\d+)', component: DealPage, props: true, meta: { title: 'titles.deal', menu: '/pipeline' } },
        { path: '/companies', component: CompaniesPage, meta: { title: 'nav.companies', menu: '/companies' } },
        { path: '/companies/:id(\\d+)', component: CompanyPage, props: true, meta: { title: 'titles.company', menu: '/companies' } },
        { path: '/contacts', component: ContactsPage, meta: { title: 'nav.contacts', menu: '/contacts' } },
        {
            path: '/activities',
            component: ActivitiesPage,
            props: (route) => ({ tab: ACTIVITY_TABS.includes(route.query.tab) ? route.query.tab : 'overdue' }),
            meta: { title: 'nav.activities', menu: '/activities' },
        },
        { path: '/quotes', component: QuotesPage, props: (route) => ({ tab: route.query.tab }), meta: { title: 'nav.quotes', menu: '/quotes' } },
        { path: '/quotes/new', component: QuoteEditorPage, props: (route) => ({ dealId: route.query.deal, copyOf: route.query.copy }), meta: { title: 'titles.newQuote', menu: '/quotes' } },
        { path: '/quotes/:id(\\d+)', component: QuotePage, props: true, meta: { title: 'titles.quote', menu: '/quotes' } },
        { path: '/quotes/:id(\\d+)/edit', component: QuoteEditorPage, props: true, meta: { title: 'titles.editQuote', menu: '/quotes' } },
        { path: '/products', component: ProductsPage, meta: { title: 'nav.products', menu: '/products' } },
        { path: '/targets', component: TargetsPage, meta: { title: 'nav.targets', menu: '/targets' } },
        { path: '/reports', component: ReportsPage, props: (route) => ({ tab: route.query.tab in REPORTS ? route.query.tab : 'forecast' }), meta: { title: 'nav.reports', menu: '/reports' } },
        { path: '/team', component: TeamPage, meta: { title: 'nav.team', menu: '/team', allowed: () => auth.leadsTeam } },
        { path: '/users', component: UsersPage, meta: { title: 'nav.users', menu: '/users', allowed: () => auth.can('manage_users') } },
        {
            path: '/customize',
            component: CustomizePage,
            props: (route) => ({ tab: CUSTOMIZE_TABS.includes(route.query.tab) ? route.query.tab : 'templates' }),
            meta: { title: 'nav.customize', menu: '/customize', allowed: () => auth.can('customize') },
        },
        { path: '/forbidden', name: 'forbidden', component: ForbiddenPage, meta: { title: 'titles.forbidden' } },
        { path: '/:pathMatch(.*)*', redirect: '/' },
    ],
    scrollBehavior: (to, from, savedPosition) => (to.path === from.path ? undefined : (savedPosition ?? { top: 0 })),
});

// Every page except the login page needs a token; three pages also need a role.
router.beforeEach(async (to) => {
    if (to.meta.guest) return auth.isLoggedIn ? '/' : true;
    const login = { name: 'login', query: to.fullPath === '/' ? {} : { redirect: to.fullPath } };
    if (!auth.isLoggedIn) return login;

    // After signing in or a refresh we only have the token, so fetch the user and the setup first.
    if (!auth.user) {
        try {
            const [me] = await Promise.all([api.get('/me'), loadSetup()]);
            auth.user = me.data;
        } catch (e) {
            // Also drop the token when the server is down: with a token but no user, the login page would send us back here forever.
            auth.setToken(null);
            toast.error(e.message);
            return login;
        }
    }

    if (to.meta.allowed && !to.meta.allowed()) return { name: 'forbidden' };
});

export default router;
