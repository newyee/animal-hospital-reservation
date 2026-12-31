import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test } from 'vitest';
import { createMemoryHistory } from 'vue-router';
import { owner, staff, stubApi } from '@/testing';
import { createAppRouter } from './index';

beforeEach(() => setActivePinia(createPinia()));

async function open(url: string) {
    const router = createAppRouter(createMemoryHistory());
    await router.push(url);

    return router;
}

test.each(['/reservation', '/admin/reservations'])(
    'ログインしていない人が %s を開くと、ログイン画面に移動する',
    async (url) => {
        stubApi([401]);

        const router = await open(url);

        expect(router.currentRoute.value.fullPath).toBe('/login');
    },
);

test.each([
    ['飼い主', owner, '/reservation', 'reservation'],
    ['スタッフ', staff, '/admin/reservations', 'admin-reservations'],
])('%s は自分用の画面を開ける', async (_, user, url, name) => {
    stubApi([200, user]);

    expect((await open(url)).currentRoute.value.name).toBe(name);
});

test.each([
    ['飼い主', owner, '/admin/reservations'],
    ['スタッフ', staff, '/reservation'],
])('%s がもう一方の画面を開くと、URL はそのままで権限がない画面になる', async (_, user, url) => {
    stubApi([200, user]);

    const { currentRoute } = await open(`${url}?date=2027-01-05`);

    expect(currentRoute.value.name).toBe('forbidden');
    expect(currentRoute.value.fullPath).toBe(`${url}?date=2027-01-05`);
});

test.each([
    ['飼い主', owner, '/reservation'],
    ['スタッフ', staff, '/admin/reservations'],
])('ログイン中の%sがログイン画面を開くと、自分用の画面に移動する', async (_, user, url) => {
    stubApi([200, user]);

    expect((await open('/login')).currentRoute.value.fullPath).toBe(url);
});

test('誰でも見られる画面では、API を呼ばない', async () => {
    const fetch = stubApi();

    const router = await open('/');
    await router.push('/unknown');

    expect(router.currentRoute.value.name).toBe('not-found');
    expect(fetch).not.toHaveBeenCalled();
});

test('API が失敗したら、ログイン画面ではなくエラーの画面にする', async () => {
    stubApi([500]);

    expect((await open('/reservation')).currentRoute.value.name).toBe('load-error');
});
