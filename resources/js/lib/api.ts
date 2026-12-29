/** Small JSON calls that must not touch the page (the chat, the activity check). Pages go through Inertia. */
type Route = { url: string; method: string };

export const NO_ANSWER = 'The app does not answer. Is it still running?';

export class ApiError extends Error {
    constructor(
        message: string,
        readonly status: number,
    ) {
        super(message);
    }
}

const xsrfToken = () =>
    decodeURIComponent(
        document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
    );

const explain = (status: number, body: unknown): string => {
    const { errors, message } = (body ?? {}) as {
        errors?: Record<string, string[]>;
        message?: string;
    };
    if (errors) return Object.values(errors)[0]?.[0] ?? 'Check the text.';
    if (status === 401 || status === 419) return 'Reload the page to sign in.';
    if (status === 429) return 'That was a lot at once. Wait a minute.';
    return message || `The app answered with an error (${status}).`;
};

export async function api<T>(route: Route, data?: unknown): Promise<T> {
    const response = await fetch(route.url, {
        method: route.method.toUpperCase(),
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(data === undefined
                ? {}
                : { 'Content-Type': 'application/json' }),
        },
        body: data === undefined ? undefined : JSON.stringify(data),
    });
    const body: unknown = await response.json().catch(() => null);
    if (!response.ok)
        throw new ApiError(explain(response.status, body), response.status);
    return body as T;
}
