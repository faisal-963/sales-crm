import { reactive, ref } from 'vue';
import { api } from '../api';
import { applySetup } from '../setup';

/**
 * The Customize page's data. Every change answers with the whole setup, so after a change the page and
 * all other screens show the new state without another request.
 *
 * `data` is the setup plus `usage` (how many records use each item), `business` and `templates`.
 */
export function useSetupAdmin() {
    const data = ref(null);
    const error = ref(null);

    async function accept(request) {
        const response = await request;
        data.value = response.data;
        applySetup(response.data);
    }

    async function load() {
        error.value = null;
        await accept(api.get('/setup/details')).catch((e) => (error.value = e));
    }
    load();

    /** The changes throw like api does, so forms and dialogs can show the reason. */
    return reactive({
        data,
        error,
        load,
        /** kind: 'stages', 'choices' or 'fields'; `id` is absent for a new item. */
        save: (kind, id, values) => accept(id ? api.put(`/setup/${kind}/${id}`, values) : api.post(`/setup/${kind}`, values)),
        remove: (kind, id, moveTo) => accept(api.del(`/setup/${kind}/${id}${moveTo ? `?move_to=${encodeURIComponent(moveTo)}` : ''}`)),
        reorder: (kind, ids) => accept(api.put(`/setup/${kind}/order`, { ids })),
        saveBusiness: (values) => accept(api.put('/setup/business', values)),
        useTemplate: (key) => accept(api.post(`/setup/templates/${key}`)),
    });
}
