import { afterEach, expect, test, vi } from 'vitest';
import { stubApi } from '@/testing';
import { api, setUnauthorizedHandler } from './client';

afterEach(() => {
    document.cookie = 'XSRF-TOKEN=; max-age=0';
    setUnauthorizedHandler(() => {});
});

test('データを送るときは、Cookie の CSRF 対策の値を付ける', async () => {
    document.cookie = 'XSRF-TOKEN=abc%3D';
    const fetch = stubApi([204]);

    await api.post('/api/logout');

    expect(fetch.mock.calls[0]?.[1]?.headers).toMatchObject({ 'X-XSRF-TOKEN': 'abc=' });
});

test('CSRF 対策の値の期限が切れていたら、取り直して 1 回だけやり直す', async () => {
    const fetch = stubApi([419], [204], [200, { ok: true }]);

    await expect(api.post('/api/login', {})).resolves.toEqual({ ok: true });

    expect(fetch.mock.calls.map(([path]) => path)).toEqual([
        '/api/login',
        '/sanctum/csrf-cookie',
        '/api/login',
    ]);
});

test('やり直しても 419 なら、エラーにする', async () => {
    stubApi([419], [204], [419]);

    await expect(api.post('/api/login', {})).rejects.toMatchObject({ status: 419 });
});

test('入力の間違いは、表示するメッセージにして返す', async () => {
    stubApi([422, { errors: { email: ['A'], password: ['B'] } }]);

    await expect(api.post('/api/login', {})).rejects.toMatchObject({
        status: 422,
        messages: ['A', 'B'],
    });
});

test('401 のときは、登録した処理を呼ぶ', async () => {
    const handler = vi.fn();
    setUnauthorizedHandler(handler);
    stubApi([401]);

    await expect(api.get('/api/user')).rejects.toMatchObject({ status: 401 });

    expect(handler).toHaveBeenCalledOnce();
});
