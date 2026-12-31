import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test } from 'vitest';
import { createMemoryHistory } from 'vue-router';
import AppHeader from '@/components/AppHeader.vue';
import { createAppRouter } from '@/router';
import { useAuthStore } from '@/stores/auth';
import { owner, staff, stubApi } from '@/testing';
import LoginPage from './LoginPage.vue';

let pinia: ReturnType<typeof createPinia>;

beforeEach(() => {
    pinia = createPinia();
    setActivePinia(pinia);
});

async function openLogin() {
    const router = createAppRouter(createMemoryHistory());
    await router.push('/login');
    const page = mount(LoginPage, { global: { plugins: [pinia, router] } });

    return { router, page };
}

async function submit(page: Awaited<ReturnType<typeof openLogin>>['page']) {
    await page.get('#email').setValue('hanako@example.com');
    await page.get('#password').setValue('secret');
    await page.get('form').trigger('submit');
    await flushPromises();
}

test.each([
    ['飼い主', owner, '/reservation'],
    ['スタッフ', staff, '/admin/reservations'],
])('%s がログインすると、自分用の画面に移動する', async (_, user, url) => {
    const fetch = stubApi([401], [200, user]);
    const { router, page } = await openLogin();

    await submit(page);

    expect(router.currentRoute.value.fullPath).toBe(url);
    expect(fetch.mock.calls[1]?.[1]?.body).toBe(
        JSON.stringify({ email: 'hanako@example.com', password: 'secret' }),
    );
});

test.each([422, 429])('失敗（%i）したら、API のメッセージを表示する', async (status) => {
    stubApi([401], [status, { errors: { email: ['API のメッセージ'] } }]);
    const { router, page } = await openLogin();

    await submit(page);

    expect(page.get('[role=alert]').text()).toBe('API のメッセージ');
    expect(router.currentRoute.value.name).toBe('login');
    // もう一度入力して送れる
    expect(page.get<HTMLInputElement>('#email').element.value).toBe('hanako@example.com');
    expect(page.get<HTMLInputElement>('#password').element.value).toBe('');
    expect(page.get('button').attributes('disabled')).toBeUndefined();
});

test('サーバーのエラーなら、時間をおくように案内する', async () => {
    stubApi([401], [500, { message: 'Server Error' }]);
    const { page } = await openLogin();

    await submit(page);

    expect(page.get('[role=alert]').text()).toContain('時間をおいて');
});

test('送っている間にもう一度押しても、1 回しか送らない', async () => {
    const fetch = stubApi([401], [200, owner]);
    const { page } = await openLogin();

    void page.get('form').trigger('submit');
    void page.get('form').trigger('submit');
    await flushPromises();

    expect(fetch).toHaveBeenCalledTimes(2);
});

test('時間がたってログインが切れたときだけ、案内を表示する', async () => {
    stubApi([200, owner]);
    const auth = useAuthStore();
    await auth.load();

    expect(auth.expire()).toBe(true);
    const { page } = await openLogin();
    expect(page.get('[role=status]').text()).toContain('もう一度ログインしてください');

    // 初めからログインしていない人には出さない
    auth.expired = false;
    expect(auth.expire()).toBe(false);
    expect(auth.expired).toBe(false);
});

test.each([204, 401])(
    'ログアウト（%i）すると、案内なしでログイン画面に移動する',
    async (status) => {
        stubApi([200, owner], [status]);
        const router = createAppRouter(createMemoryHistory());
        await router.push('/reservation');
        const header = mount(AppHeader, { global: { plugins: [pinia, router] } });
        expect(header.text()).toContain('山田花子');

        await header.get('button').trigger('click');
        await flushPromises();

        expect(router.currentRoute.value.name).toBe('login');
        expect(useAuthStore().expired).toBe(false);
    },
);

test('ログアウトに失敗したら、ログイン中のままエラーを表示する', async () => {
    stubApi([200, owner], [500]);
    const router = createAppRouter(createMemoryHistory());
    await router.push('/reservation');
    const header = mount(AppHeader, { global: { plugins: [pinia, router] } });

    await header.get('button').trigger('click');
    await flushPromises();

    expect(header.get('[role=alert]').text()).toContain('ログアウトできませんでした');
    expect(router.currentRoute.value.name).toBe('reservation');
});
