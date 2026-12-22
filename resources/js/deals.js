import { auth } from './auth';
import { codes } from './labels';

const CLOSED = ['won', 'lost']; // these two always exist; the admin decides on the others

export const isClosedStage = (stage) => CLOSED.includes(stage);
export const isClosed = (deal) => isClosedStage(deal.stage);

/** Closed deals come back in the last open stage. */
export const reopenStage = () => codes('stages').filter((stage) => !isClosedStage(stage)).at(-1);

/**
 * The stages this user may move a deal to: an open deal can go anywhere,
 * a closed one can only be reopened, and only by a manager or admin.
 * The board uses it to decide which columns accept a drop, and both "Move to…" menus list it.
 */
export function allowedStages(deal) {
    if (isClosed(deal)) return auth.leadsTeam ? [reopenStage()] : [];
    return codes('stages').filter((stage) => stage !== deal.stage);
}
