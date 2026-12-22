import { date as formatDate, dateTime as formatDateTime, money, number } from './kit/i18n';
import { prefs } from './kit/prefs';

// Display helpers on top of the kit. The API sends money as "1250.00", dates as "2026-12-31" and date-times as ISO 8601.
export { money, number };

export const date = (value) => formatDate(value) || '—';
export const dateTime = (value) => formatDateTime(value) || '—';

/** "2026-12" → "Dec 2026", or only "Dec" for chart axes. */
export const month = (value, withYear = true) => formatDate(`${value}-01`, { month: 'short', ...(withYear && { year: 'numeric' }) });

/** "12500.00" → "12.5K" / "12.5 ألف" */
export const shortMoney = (amount) =>
    new Intl.NumberFormat(prefs.locale === 'ar' ? 'ar-u-nu-latn' : 'en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(Number(amount));

/**
 * Invisible marks that keep a piece of text together inside a sentence of the other direction, like <bdi> does in HTML.
 * Without them "12.5%" in an Arabic sentence reads "%12.5", and a name's full stop jumps to the other side.
 */
export const isolate = (text) => `\u2068${text}\u2069`; // direction from its first letter: names, titles
export const leftToRight = (text) => `\u2066${text}\u2069`;

export const percent = (value) => leftToRight(`${Number(value)}%`); // "12.50" → "12.5%"

const pad = (value) => String(value).padStart(2, '0');

/** Date object → the value of an <input type="date">, in the user's own time zone. */
export const toDateInput = (day) => `${day.getFullYear()}-${pad(day.getMonth() + 1)}-${pad(day.getDate())}`;

/** Date object or ISO string → the value of an <input type="datetime-local">, in the user's own time zone. */
export function toDateTimeInput(value) {
    const day = new Date(value);
    return `${toDateInput(day)}T${pad(day.getHours())}:${pad(day.getMinutes())}`;
}

/** Today plus some days, e.g. for a default "valid until". */
export function daysFromNow(days) {
    const day = new Date();
    day.setDate(day.getDate() + days);
    return day;
}

/**
 * A company's website as a safe link. People type "example.com" as often as "https://example.com",
 * and forcing http(s) also stops a "javascript:" address from running when someone clicks it.
 */
export const websiteUrl = (website) => (/^https?:\/\//i.test(website) ? website : `https://${website}`);
