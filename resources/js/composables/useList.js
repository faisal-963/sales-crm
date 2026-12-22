import { onMounted, reactive, ref, watch } from 'vue';
import { api, query } from '../api';

/**
 * State for a paginated, filtered table.
 *
 *   const list = useList('/companies', () => ({ search: search.value, type: type.value }));
 *
 * `filters` is a function so Vue can watch what it reads: any change goes back to page 1 and reloads.
 * While reloading, the old rows stay (dimmed by ListTable) so the page does not jump.
 */
export function useList(path, filters = () => ({})) {
    const rows = ref([]);
    const meta = ref(null);
    const loading = ref(true);
    const error = ref(null);
    const page = ref(1);
    let latestRequest = 0;

    async function load() {
        const requestId = ++latestRequest;
        loading.value = true;
        error.value = null;
        try {
            const response = await api.get(`${path}${query({ ...filters(), page: page.value })}`);
            if (requestId !== latestRequest) return; // a newer search already started; ignore this answer

            // Deleting the last row of the last page leaves that page empty: step back to the new last page.
            if (!response.data.length && page.value > 1) return goTo(Math.min(page.value - 1, response.meta.last_page));

            rows.value = response.data;
            meta.value = response.meta;
        } catch (e) {
            if (requestId === latestRequest) error.value = e;
        } finally {
            if (requestId === latestRequest) loading.value = false;
        }
    }

    function goTo(next) {
        page.value = next;
        return load();
    }

    watch(filters, () => goTo(1));
    onMounted(load);

    return reactive({ rows, meta, loading, error, load, goTo });
}
