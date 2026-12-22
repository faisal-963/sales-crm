import { reactive, ref, watch } from 'vue';
import { api } from '../api';

/**
 * Loads one thing from the API: a deal, a quote, a report.
 *
 *   const deal = useResource(() => `/deals/${props.id}`);
 *
 * `data` is null until the first answer (show a skeleton), and stays on screen while load() refreshes it.
 * A different URL (another id) starts again from null.
 */
export function useResource(url) {
    const data = ref(null);
    const error = ref(null);
    let latestRequest = 0;

    async function load() {
        const requestId = ++latestRequest;
        try {
            const response = await api.get(url());
            if (requestId !== latestRequest) return;
            data.value = response.data;
            error.value = null;
        } catch (e) {
            if (requestId === latestRequest) error.value = e;
        }
    }

    watch(
        url,
        () => {
            data.value = null;
            load();
        },
        { immediate: true },
    );

    return reactive({ data, error, load });
}
