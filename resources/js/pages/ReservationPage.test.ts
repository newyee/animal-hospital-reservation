import { type VueWrapper, flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { expect, test, vi } from 'vitest';
import { createMemoryHistory } from 'vue-router';
import { createAppRouter } from '@/router';
import { stubApi } from '@/testing';
import ReservationPage from './ReservationPage.vue';

const upcoming = { id: 1, date: '2027-01-18', start_time: '09:00', can_cancel: true };
const finished = { id: 2, date: '2026-12-14', start_time: '17:30', can_cancel: false };

function day(date: string, slots: Record<string, string> = { '10:00': 'available' }) {
    return {
        data: {
            date,
            first_date: '2027-01-15',
            last_date: '2027-02-15',
            slots: Object.entries(slots).map(([start_time, status]) => ({ start_time, status })),
        },
    };
}

async function open() {
    const page = mount(ReservationPage, {
        global: { plugins: [createPinia(), createAppRouter(createMemoryHistory())] },
    });
    await flushPromises();

    return page;
}

function button(page: VueWrapper, text: string) {
    const found = page.findAll('button').find((b) => b.text().includes(text));
    if (!found) throw new Error(`「${text}」のボタンがない`);

    return found;
}

async function click(page: VueWrapper, text: string) {
    await button(page, text).trigger('click');
    await flushPromises();
}

const calls = (fetch: ReturnType<typeof stubApi>) =>
    fetch.mock.calls.map(([path, init]) => `${init?.method} ${path}`);

test('今日の空き状況を表示し、空きの枠だけ選べる', async () => {
    const slots = { '09:00': 'past', '09:30': 'reserved', '10:00': 'available', '10:30': 'closed' };
    const fetch = stubApi([200, day('2027-01-15', slots)], [200, { data: [] }]);

    const page = await open();

    expect(calls(fetch)).toEqual(['GET /api/availability', 'GET /api/reservations']);
    expect(page.text()).toContain('2027年1月15日(金)');
    expect(
        page.findAll('ul button').map((b) => [b.text(), b.attributes('disabled') === undefined]),
    ).toEqual([
        ['09:00受付終了', false],
        ['09:30埋まり', false],
        ['10:00空き', true],
        ['10:30休診', false],
    ]);
    expect(page.get('#date').attributes()).toMatchObject({ min: '2027-01-15', max: '2027-02-15' });
});

test('枠を選んで予約すると、一覧と空き状況が新しくなる', async () => {
    const fetch = stubApi(
        [200, day('2027-01-18', { '09:00': 'available' })],
        [200, { data: [] }],
        [201, { data: upcoming }],
        [200, day('2027-01-18', { '09:00': 'reserved' })],
        [200, { data: [upcoming] }],
    );
    const page = await open();

    await click(page, '09:00');
    await click(page, '2027年1月18日(月) 09:00 に予約する');

    expect(fetch.mock.calls[2]?.[1]?.body).toBe(
        JSON.stringify({ date: '2027-01-18', start_time: '09:00' }),
    );
    expect(page.get('[role=status]').text()).toBe('2027年1月18日(月) 09:00 に予約しました。');
    expect(page.get('section').text()).toContain('2027年1月18日(月) 09:00');
    expect(button(page, '09:00').text()).toContain('埋まり');
});

test('ほかの人に先に予約されたら、理由を表示して空き状況を新しくする', async () => {
    stubApi(
        [200, day('2027-01-15')],
        [200, { data: [] }],
        [409, { errors: { start_time: ['その枠は埋まりました。'] } }],
        [200, day('2027-01-15', { '10:00': 'reserved' })],
        [200, { data: [] }],
    );
    const page = await open();

    await click(page, '10:00');
    await click(page, 'に予約する');

    expect(page.get('[role=alert]').text()).toBe('その枠は埋まりました。');
    expect(button(page, '10:00').text()).toContain('埋まり');
});

test('予約ボタンを続けて押しても、1 回しか送らない', async () => {
    const fetch = stubApi(
        [200, day('2027-01-15')],
        [200, { data: [] }],
        [201, { data: upcoming }],
        [200, day('2027-01-15')],
        [200, { data: [upcoming] }],
    );
    const page = await open();
    await click(page, '10:00');

    const reserve = button(page, 'に予約する');
    void reserve.trigger('click');
    void reserve.trigger('click');
    await flushPromises();

    expect(calls(fetch).filter((call) => call.startsWith('POST'))).toHaveLength(1);
});

test('まだ来ていない予約があると、空き状況は見られるが選べない', async () => {
    stubApi([200, day('2027-01-15')], [200, { data: [upcoming] }]);

    const page = await open();

    expect(page.text()).toContain('予約は 1 人 1 件までです');
    expect(button(page, '10:00').text()).toContain('空き');
    expect(button(page, '10:00').attributes('disabled')).toBeDefined();
});

test('終わった予約だけなら、新しく予約できる。終わった予約はキャンセルできない', async () => {
    stubApi([200, day('2027-01-15')], [200, { data: [finished] }]);

    const page = await open();

    expect(page.text()).toContain('2026年12月14日(月) 17:30');
    expect(page.findAll('button').some((b) => b.text() === 'キャンセル')).toBe(false);
    expect(button(page, '10:00').attributes('disabled')).toBeUndefined();
});

test('キャンセルは、確認してから送る', async () => {
    const fetch = stubApi(
        [200, day('2027-01-15')],
        [200, { data: [upcoming] }],
        [204],
        [200, day('2027-01-15')],
        [200, { data: [] }],
    );
    const page = await open();

    await click(page, 'キャンセル');
    await click(page, 'やめる');
    expect(fetch).toHaveBeenCalledTimes(2);

    await click(page, 'キャンセル');
    await click(page, 'キャンセルする');

    expect(calls(fetch)[2]).toBe('DELETE /api/reservations/1');
    expect(page.get('[role=status]').text()).toContain('予約をキャンセルしました');
    expect(page.text()).toContain('予約はありません');
});

test('開始時刻を過ぎていてキャンセルできなかったら、理由を表示して一覧を新しくする', async () => {
    stubApi(
        [200, day('2027-01-18', { '09:00': 'reserved' })],
        [200, { data: [upcoming] }],
        [409, { errors: { reservation: ['開始時刻を過ぎた予約はキャンセルできません。'] } }],
        [200, day('2027-01-18', { '09:00': 'past' })],
        [200, { data: [{ ...upcoming, can_cancel: false }] }],
    );
    const page = await open();

    await click(page, 'キャンセル');
    await click(page, 'キャンセルする');

    expect(page.get('[role=alert]').text()).toBe('開始時刻を過ぎた予約はキャンセルできません。');
    expect(page.get('section').text()).toContain('2027年1月18日(月) 09:00終了');
    expect(button(page, '09:00').text()).toContain('受付終了');
});

test('通信できずにキャンセルに失敗したら、一覧から消さずにエラーを表示する', async () => {
    stubApi([200, day('2027-01-15')], [200, { data: [upcoming] }], [500], [500], [500]);
    const page = await open();

    await click(page, 'キャンセル');
    await click(page, 'キャンセルする');

    expect(page.get('[role=alert]').text()).toContain('キャンセルできませんでした');
    expect(page.get('section').text()).toContain('2027年1月18日(月) 09:00');
});

test('日付を続けて変えたら、遅れて届いた前の日付の結果は表示しない', async () => {
    stubApi([200, day('2027-01-15')], [200, { data: [] }]);
    const page = await open();

    const replies: ((response: Response) => void)[] = [];
    vi.stubGlobal('fetch', () => new Promise<Response>((resolve) => replies.push(resolve)));
    await page.get('#date').setValue('2027-01-18');
    await page.get('#date').trigger('change');
    await page.get('#date').setValue('2027-01-19');
    await page.get('#date').trigger('change');

    replies.at(-1)?.(new Response(JSON.stringify(day('2027-01-19'))));
    await flushPromises();
    replies[0]?.(new Response(JSON.stringify(day('2027-01-18'))));
    await flushPromises();

    expect(page.text()).toContain('2027年1月19日(火)');
    expect(page.text()).not.toContain('2027年1月18日(月)');
});

test('読み込みに失敗したら、もう一度読み込める', async () => {
    stubApi([500], [200, { data: [] }], [200, day('2027-01-15')]);
    const page = await open();
    expect(page.get('[role=alert]').text()).toContain('空き状況を読み込めませんでした。');

    await click(page, 'もう一度読み込む');

    expect(page.find('[role=alert]').exists()).toBe(false);
    expect(page.text()).toContain('2027年1月15日(金)');
});
