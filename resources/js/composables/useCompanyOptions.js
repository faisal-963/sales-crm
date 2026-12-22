import { reactive, watch } from 'vue';
import { api } from '../api';

/**
 * The contacts and deals of the company chosen in a form, for the "Contact" and "Deal" dropdowns.
 * `companyId` is a function returning the id, or something empty while no company is chosen.
 */
export function useCompanyOptions(companyId) {
    const options = reactive({ contacts: [], deals: [] });

    watch(
        companyId,
        async (id) => {
            Object.assign(options, { contacts: [], deals: [] });
            if (!id) return;
            try {
                const { data } = await api.get(`/companies/${id}`);
                if (id === companyId()) Object.assign(options, { contacts: data.contacts, deals: data.deals });
            } catch {
                // The dropdowns stay empty; both fields are optional.
            }
        },
        { immediate: true },
    );

    return options;
}
