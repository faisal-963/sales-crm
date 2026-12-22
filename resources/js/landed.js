import { ref } from 'vue';

/**
 * Remembers what was just created, saved or moved, so its row or card can "land" (the kit's .land animation).
 *
 *   land('deals', 5);                                   // after saving
 *   :class="{ land: isLanded('deals', deal.id) }"       // on the row
 */
const landed = ref('');
let timer;

export function land(kind, id) {
    landed.value = `${kind}/${id}`;
    clearTimeout(timer);
    timer = setTimeout(() => (landed.value = ''), 3000); // long enough for the list to reload first
}

export const isLanded = (kind, id) => landed.value === `${kind}/${id}`;
