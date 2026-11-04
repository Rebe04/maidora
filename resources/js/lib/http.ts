/** Minimal JSON helpers for admin widgets that live outside Inertia's page cycle (the media picker). */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

const baseHeaders = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

export class ValidationError extends Error {
    constructor(public errors: Record<string, string[]>) {
        super(Object.values(errors)[0]?.[0] ?? 'The given data was invalid.');
    }
}

async function parse<T>(response: Response): Promise<T> {
    if (response.status === 422) throw new ValidationError((await response.json()).errors ?? {});
    if (response.status === 419) throw new Error('Your session expired. Please reload the page and try again.');
    if (!response.ok) throw new Error(`Request failed (${response.status})`);

    return response.json() as Promise<T>;
}

export async function getJson<T>(url: string): Promise<T> {
    return parse<T>(await fetch(url, { headers: baseHeaders, credentials: 'same-origin' }));
}

export async function postForm<T>(url: string, body: FormData): Promise<T> {
    return parse<T>(await fetch(url, { method: 'POST', body, credentials: 'same-origin', headers: { ...baseHeaders, 'X-XSRF-TOKEN': xsrfToken() } }));
}
