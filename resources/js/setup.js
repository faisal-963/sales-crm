import { reactive } from 'vue';
import { api } from './api';
import { prefs } from './kit/prefs';

/**
 * How this CRM is set up: stages, types, custom fields and currency, as an admin arranged them on the
 * Customize page. Loaded once after sign-in (router.js). To change it, see composables/useSetupAdmin.js.
 */
export const setup = reactive({ stages: [], company_types: [], activity_types: [], fields: { company: [], contact: [], deal: [] }, currency: '' });

export function applySetup({ stages, company_types, activity_types, fields, currency }) {
    Object.assign(setup, { stages, company_types, activity_types, fields, currency });
}

export async function loadSetup() {
    applySetup((await api.get('/setup')).data);
}

/** The name of a stage, type, field or option in the user's language. Call it while rendering, like t(). */
export const nameOf = (item) => item.name[prefs.locale];

/** "Value" → "Value (USD)". Amounts themselves stay plain numbers, so columns stay easy to compare. */
export const withCurrency = (text) => (setup.currency ? `${text} (${setup.currency})` : text);
