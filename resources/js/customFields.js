import { date, number } from './format';
import { t } from './kit/i18n';
import { nameOf, setup } from './setup';

/** The values for a form: a fresh { key: value } with '' for whatever is still empty. `record` is absent when creating. */
export const customInput = (entity, record) => Object.fromEntries(setup.fields[entity].map(({ key }) => [key, record?.custom[key] ?? '']));

/** A stored value as text: the name of the option, "Yes", a written-out date. '' when empty. */
export function customText(field, value) {
    if (value === null || value === undefined) return '';
    if (field.type === 'yes_no') return t(value ? 'common.yes' : 'common.no');
    if (field.type === 'date') return date(value);
    if (field.type === 'number') return number(value, { maximumFractionDigits: 6 });
    if (field.type === 'choice') return nameOf(field.options.find(({ key }) => key === value) ?? { name: { en: value, ar: value } });
    return value;
}
