import { t } from './kit/i18n';
import { nameOf, setup } from './setup';

/**
 * Words and badge colours for the codes of the API: label('stages', 'won') → "Won" / "تم البيع".
 * The admin decides on stages and types, so those come from the setup. The rest is part of the app:
 * the words are in messages/ under the same name, the order and colours are here.
 *
 * Tones: `act` finished well, `piece` in progress, `warn` needs somebody, `soft` neutral or over.
 */
const FIXED = {
    quoteStatuses: { draft: 'soft', pending_approval: 'warn', approved: 'act', sent: 'piece', accepted: 'act', declined: 'soft' },
    roles: { rep: 'soft', manager: 'piece', admin: 'act' },
};
const EDITABLE = {
    stages: () => setup.stages,
    companyTypes: () => setup.company_types,
    activityTypes: () => setup.activity_types,
};
const TONES = { stages: { won: 'act', lost: 'soft' }, companyTypes: { lead: 'warn', customer: 'act' }, activityTypes: {} };

/** The codes to choose from, in display order. */
export const codes = (group) => (group in FIXED ? Object.keys(FIXED[group]) : EDITABLE[group]().filter((item) => !item.deleted).map((item) => item.key));

/** Call it while rendering, so the text follows the language. An unknown code is shown as it is. */
export function label(group, code) {
    if (group in FIXED) return code in FIXED[group] ? t(`${group}.${code}`) : code;
    const item = EDITABLE[group]().find(({ key }) => key === code);
    return item ? nameOf(item) : code;
}

export const tone = (group, code) => (group in FIXED ? FIXED[group][code] : (TONES[group][code] ?? 'piece'));
