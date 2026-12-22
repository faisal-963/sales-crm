import { reactive } from 'vue';
import { api } from './api';

/**
 * Overdue / today / upcoming counts, shared by the sidebar badge and the tabs of the Activities page.
 * null means "not loaded yet", so the UI can show nothing instead of a misleading 0.
 */
export const activityCounts = reactive({ overdue: null, today: null, upcoming: null });

export async function refreshActivityCounts() {
    try {
        Object.assign(activityCounts, (await api.get('/activities/counts')).data);
    } catch {
        // Only a badge: the page itself reports real loading problems.
    }
}

export function clearActivityCounts() {
    Object.assign(activityCounts, { overdue: null, today: null, upcoming: null });
}
