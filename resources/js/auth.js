import { reactive } from 'vue';

// The Sanctum token is kept in localStorage so a page refresh keeps the user signed in.
// The user (role, discount_limit and `can` flags) comes from GET /api/me.
const KEY = 'sales_crm_token';

/** UI-side checks only, to hide what the user may not do. The API enforces every rule itself. */
export const auth = reactive({
    token: localStorage.getItem(KEY),
    user: null,

    get isLoggedIn() {
        return Boolean(this.token);
    },

    /** Managers and admins see other people's work: owner filters, approvals, the team report, reopening deals. */
    get leadsTeam() {
        return ['manager', 'admin'].includes(this.user?.role);
    },

    /** auth.can('manage_users') or auth.can('assign_owner'), as decided by the API. */
    can(ability) {
        return this.user?.can?.[ability] ?? false;
    },

    setToken(token) {
        this.token = token;
        token ? localStorage.setItem(KEY, token) : localStorage.removeItem(KEY);
        if (!token) this.user = null;
    },
});
