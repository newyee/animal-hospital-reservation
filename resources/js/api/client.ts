/** API がエラーを返したことを表す。status は HTTP の番号（401 や 422 など） */
export class ApiError extends Error {
    constructor(
        readonly status: number,
        /** 画面に表示できる、入力の間違いなどのメッセージ */
        readonly messages: string[],
    ) {
        super(`API error: ${status}`);
        this.name = 'ApiError';
    }
}

let onUnauthorized = () => {};

/** ログインが切れていた（401）ときにすることを登録する。app.ts で 1 回だけ呼ぶ */
export function setUnauthorizedHandler(handler: () => void): void {
    onUnauthorized = handler;
}

/**
 * Laravel が Cookie に入れた、CSRF 対策の値を読む。
 * 別のサイトからはこの Cookie を読めないので、送り返せれば、このアプリの画面からだと分かる。
 */
function csrfToken(): string {
    const value = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1];

    return value ? decodeURIComponent(value) : '';
}

function send(method: string, path: string, body?: unknown): Promise<Response> {
    return fetch(path, {
        method,
        headers: {
            Accept: 'application/json',
            ...(body !== undefined && { 'Content-Type': 'application/json' }),
            ...(method !== 'GET' && { 'X-XSRF-TOKEN': csrfToken() }),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
}

async function toApiError(response: Response): Promise<ApiError> {
    const json = (await response.json().catch(() => null)) as {
        errors?: Record<string, string[]>;
    } | null;

    return new ApiError(response.status, Object.values(json?.errors ?? {}).flat());
}

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
    let response = await send(method, path, body);

    // 画面を長く開いたままだと、CSRF 対策の値の期限が切れる。取り直して 1 回だけやり直す
    if (response.status === 419) {
        await send('GET', '/sanctum/csrf-cookie');
        response = await send(method, path, body);
    }

    if (!response.ok) {
        if (response.status === 401) {
            onUnauthorized();
        }
        throw await toApiError(response);
    }

    return (response.status === 204 ? undefined : await response.json()) as T;
}

/** 画面に表示するメッセージ。API がメッセージを返さなかったとき（通信の失敗など）は fallback を使う */
export function messagesOf(error: unknown, fallback: string): string[] {
    return error instanceof ApiError && error.messages.length ? error.messages : [fallback];
}

/** API の呼び出しは、すべてここを通す */
export const api = {
    get: <T>(path: string) => request<T>('GET', path),
    post: <T = void>(path: string, body?: unknown) => request<T>('POST', path, body),
    delete: (path: string) => request<void>('DELETE', path),
};
