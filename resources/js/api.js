import { auth } from './auth';
import { t } from './kit/i18n';
import { prefs } from './kit/prefs';
import router from './router';

/**
 * Thin wrapper around fetch for the JSON API.
 * Adds the Bearer token, parses JSON, and turns error responses into ApiError
 * so pages can show validation messages next to the right field.
 */
export class ApiError extends Error {
    constructor(status, body) {
        super(friendlyMessage(status, body));
        this.status = status;
        this.errors = body?.errors ?? {};
    }
}

// 409 and 422 messages are written for people by our API, in the language we asked for, so they are shown as they are.
// The others are Laravel's technical defaults, in English only ("No query results for model…"), so we say it in plain words.
function friendlyMessage(status, body) {
    if (status === 0) return t('errors.offline');
    if (status === 401) return t('errors.signInAgain');
    if (status === 403 && (!body?.message || body.message === 'This action is unauthorized.')) return t('errors.forbidden');
    if (status === 404) return t('errors.notFound');
    if (status === 429) return t('errors.tooMany');
    if (status >= 500) return t('errors.server');
    return body?.message || t('errors.failed', { status });
}

/** Sends the request and returns the raw response, or throws an ApiError. */
async function send(method, url, data) {
    const token = auth.token;
    let response;
    try {
        response = await fetch(`/api${url}`, {
            method,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'Accept-Language': prefs.locale,
                ...(token ? { Authorization: `Bearer ${token}` } : {}),
            },
            body: data ? JSON.stringify(data) : undefined,
        });
    } catch {
        throw new ApiError(0);
    }

    // The session ended. Only if this request used the current token: a late answer must not sign out someone who just signed in.
    if (response.status === 401 && token && token === auth.token) {
        auth.setToken(null);
        router.push({ name: 'login' });
    }

    if (!response.ok) {
        throw new ApiError(response.status, await response.json().catch(() => null));
    }

    return response;
}

async function request(method, url, data) {
    const response = await send(method, url, data);
    return response.status === 204 ? null : response.json().catch(() => null); // 204 No Content → null
}

export const api = {
    get: (url) => request('GET', url),
    post: (url, data) => request('POST', url, data),
    put: (url, data) => request('PUT', url, data),
    patch: (url, data) => request('PATCH', url, data),
    del: (url) => request('DELETE', url),

    /**
     * Downloads a file. A plain <a href> cannot send the Bearer header, so we fetch the bytes
     * ourselves and click a temporary link that points at them.
     */
    async download(url, filename) {
        const blob = await (await send('GET', url)).blob();
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = filename;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000); // free the memory once the download has started
    },
};

/** Builds a query string, skipping empty filters: query({ search: '', page: 2 }) → "?page=2". */
export function query(params) {
    const entries = Object.entries(params)
        .filter(([, value]) => value !== '' && value !== null && value !== undefined && value !== false)
        .map(([key, value]) => [key, value === true ? '1' : String(value)]);

    return entries.length ? `?${new URLSearchParams(entries)}` : '';
}
