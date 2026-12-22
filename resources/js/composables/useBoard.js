import { reactive, ref, watch } from 'vue';
import { api, query } from '../api';
import { isolate } from '../format';
import { t } from '../kit/i18n';
import { label } from '../labels';
import { land } from '../landed';
import { fromCents, toCents } from '../money';
import { toast } from '../toast';

/**
 * State of the kanban board: the six columns from GET /deals/board, and moving a deal between them.
 *
 * Moves are optimistic: the card changes column at once and the request runs behind it.
 * If the API refuses, the card goes back to where it was and the reason is shown.
 */
export function useBoard(filters) {
    const stages = ref(null); // null until the first answer, so the page can show a skeleton
    const loading = ref(false);
    const error = ref(null);
    const movingId = ref(null); // the deal whose move is being saved
    let latestRequest = 0;

    async function load() {
        const requestId = ++latestRequest;
        loading.value = true;
        try {
            const response = await api.get(`/deals/board${query(filters())}`);
            if (requestId !== latestRequest) return; // the filters changed again; ignore this answer
            stages.value = response.data;
            error.value = null;
        } catch (e) {
            if (requestId === latestRequest) error.value = e;
        } finally {
            if (requestId === latestRequest) loading.value = false;
        }
    }

    watch(filters, load, { immediate: true });

    const column = (key) => stages.value.find((stage) => stage.key === key);

    /** Changes the count and total in a column header, in whole cents. */
    function adjust(stage, count, cents) {
        stage.count += count;
        stage.total_value = fromCents(toCents(stage.total_value) + cents);
    }

    /** Takes the deal out of whichever column holds it and returns its position there. */
    function take(dealId) {
        for (const stage of stages.value) {
            const index = stage.deals.findIndex((deal) => deal.id === dealId);
            if (index === -1) continue;
            const [deal] = stage.deals.splice(index, 1);
            adjust(stage, -1, -toCents(deal.value));
            return index;
        }
        return 0;
    }

    /** Puts the deal in the column of its stage, at the given position. Returns the position it had before. */
    function place(deal, index = 0) {
        const previousIndex = take(deal.id);
        const stage = column(deal.stage);
        stage.deals.splice(index, 0, deal);
        adjust(stage, 1, toCents(deal.value));
        return previousIndex;
    }

    async function move(deal, stage) {
        const previousIndex = place({ ...deal, stage });
        land('deals', deal.id);
        movingId.value = deal.id;
        try {
            const { data } = await api.post(`/deals/${deal.id}/move`, { stage });
            place(data); // the server's version: new probability, closed date…
            toast.success(t('deals.moved', { title: isolate(deal.title), stage: label('stages', data.stage) }));
        } catch (e) {
            place(deal, previousIndex);
            toast.error(e.message);
            // 404 and 409 mean someone else changed this deal meanwhile, so what we show is out of date.
            if ([404, 409].includes(e.status)) load();
        } finally {
            movingId.value = null;
        }
    }

    return reactive({ stages, loading, error, movingId, load, move, place });
}
