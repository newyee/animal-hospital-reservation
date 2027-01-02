import { type VueWrapper, flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { expect, test } from 'vitest';
import { createMemoryHistory } from 'vue-router';
import type { StaffReservation } from '@/api/admin';
import { createAppRouter } from '@/router';
import { stubApi } from '@/testing';
import ReservationsPage from './ReservationsPage.vue';

const member: StaffReservation = {
    id: 1,
    name: '山田花子',
    phone: '090-1111-1111',
    source: 'web',
    can_cancel: true,
};
const guest: StaffReservation = { ...member, id: 2, name: '鈴木一郎', source: 'phone' };

function day(date: string, reservation: StaffReservation | null = null) {
    return {
        data: {
            date,
            slots: [
                { start_time: '09:00', status: 'available', reservation: null },
                {
                    start_time: '09:30',
                    status: reservation ? 'reserved' : 'available',
                    reservation,
                },
            ],
        },
    };
}

async function open() {
    const page = mount(ReservationsPage, {
        global: { plugins: [createPinia(), createAppRouter(createMemoryHistory())] },
    });
    await flushPromises();

    return page;
}

async function click(page: VueWrapper, text: string) {
    const found = page.findAll('button').find((b) => b.text() === text);
    if (!found) throw new Error(`「${text}」のボタンがない`);
    await found.trigger('click');
    await flushPromises();
}

const rows = (page: VueWrapper) =>
    page
        .findAll('tbody tr')
        .map((row) => row.findAll('th, td').map((cell) => cell.text()))
        .map((cells) => cells.join(' / '));

test.each([
    ['Web', member],
    ['電話', guest],
])('%s の予約が、だれの予約かと連絡先つきで表示される', async (source, reservation) => {
    stubApi([200, day('2027-01-15', reservation)]);

    const page = await open();

    expect(page.get('caption').text()).toBe('2027年1月15日(金)');
    expect(rows(page)).toEqual([
        '09:00 / 空き / 電話予約を入れる',
        `09:30 / ${reservation.name} / 090-1111-1111 / ${source} / キャンセル`,
    ]);
});

test('前の日・次の日に移動できる', async () => {
    const fetch = stubApi(
        [200, day('2027-01-01')],
        [200, day('2026-12-31')],
        [200, day('2027-01-01')],
    );
    const page = await open();

    await click(page, '前の日');
    await click(page, '次の日');

    expect(fetch.mock.calls.map(([path]) => path)).toEqual([
        '/api/admin/reservations',
        '/api/admin/reservations?date=2026-12-31',
        '/api/admin/reservations?date=2027-01-01',
    ]);
});

test('確認してからキャンセルすると、枠が空きに戻る', async () => {
    const fetch = stubApi([200, day('2027-01-15', member)], [204], [200, day('2027-01-15')]);
    const page = await open();

    await click(page, 'キャンセル');
    await click(page, 'やめる');
    expect(fetch).toHaveBeenCalledTimes(1);

    await click(page, 'キャンセル');
    await click(page, 'キャンセルする');

    expect(fetch.mock.calls[1]?.[0]).toBe('/api/admin/reservations/1');
    expect(fetch.mock.calls[1]?.[1]?.method).toBe('DELETE');
    expect(page.get('[role=status]').text()).toBe(
        '2027年1月15日(金) 09:30 の 山田花子 さんの予約をキャンセルしました。',
    );
    expect(rows(page)[1]).toBe('09:30 / 空き / 電話予約を入れる');
});

test('キャンセルできなかったら、理由を表示して予約表を新しくする', async () => {
    stubApi(
        [200, day('2027-01-15', member)],
        [409, { errors: { reservation: ['開始時刻を過ぎた予約はキャンセルできません。'] } }],
        [200, day('2027-01-15', { ...member, can_cancel: false })],
    );
    const page = await open();

    await click(page, 'キャンセル');
    await click(page, 'キャンセルする');

    expect(page.get('[role=alert]').text()).toBe('開始時刻を過ぎた予約はキャンセルできません。');
    expect(rows(page)[1]).toBe('09:30 / 山田花子 / 090-1111-1111 / Web / 終了');
});

test('表示できない日付なら理由を表示し、ほかの日に移動できる', async () => {
    stubApi(
        [200, day('2027-12-31')],
        [422, { errors: { date: ['2028 年の祝日がまだ登録されていません。'] } }],
        [200, day('2027-12-31')],
    );
    const page = await open();

    await click(page, '次の日');
    expect(page.get('[role=alert]').text()).toContain('2028 年の祝日');
    expect(page.find('table').exists()).toBe(false);

    await click(page, '前の日');
    expect(page.get('caption').text()).toBe('2027年12月31日(金)');
});

const owner = { id: 5, name: '田中太郎', phone: '090-1234-5678' };
const reserved = { data: { ...guest, name: '田中太郎', phone: '090-1234-5678' } };

async function openForm(page: VueWrapper) {
    await page.get('[aria-label="09:30 に電話予約を入れる"]').trigger('click');
}

async function fillGuest(page: VueWrapper, name: string, phone: string) {
    await page.get('input[value=guest]').setValue();
    await page.get('#guest-name').setValue(name);
    await page.get('#guest-phone').setValue(phone);
    await page.get('section form').trigger('submit');
    await flushPromises();
}

const bodyOf = (call?: Parameters<typeof globalThis.fetch>) =>
    JSON.parse(call?.[1]?.body as string) as unknown;

test('会員を探して選ぶと、電話予約を登録できる', async () => {
    const fetch = stubApi(
        [200, day('2027-01-15')],
        [200, { data: [owner] }],
        [201, reserved],
        [200, day('2027-01-15', reserved.data)],
    );
    const page = await open();

    await openForm(page);
    await page.get('#keyword').setValue('田中');
    await page.get('section form').trigger('submit');
    await flushPromises();
    await page.get('input[name=owner]').setValue();
    await click(page, '登録する');

    expect(fetch.mock.calls[1]?.[0]).toBe('/api/admin/owners/search');
    expect(bodyOf(fetch.mock.calls[1])).toEqual({ keyword: '田中' });
    expect(bodyOf(fetch.mock.calls[2])).toEqual({
        date: '2027-01-15',
        start_time: '09:30',
        user_id: 5,
    });
    expect(page.get('[role=status]').text()).toBe(
        '2027年1月15日(金) 09:30 に 田中太郎 さんの電話予約を入れました。',
    );
    expect(rows(page)[1]).toContain('田中太郎');
    expect(page.find('section').exists()).toBe(false);
    expect(page.findAll('button:disabled')).toHaveLength(0);
});

test('会員が見つからなければ知らせ、登録はできない', async () => {
    stubApi([200, day('2027-01-15')], [200, { data: [] }]);
    const page = await open();

    await openForm(page);
    await page.get('#keyword').setValue('佐藤');
    await page.get('section form').trigger('submit');
    await flushPromises();

    expect(page.get('section [role=status]').text()).toContain('見つかりませんでした');
    const button = page.findAll('button').find((b) => b.text() === '登録する');
    expect(button?.attributes('disabled')).toBeDefined();
});

test('会員でない人は、名前と電話番号で登録できる', async () => {
    const fetch = stubApi(
        [200, day('2027-01-15')],
        [200, { data: [] }],
        [201, { data: guest }],
        [200, day('2027-01-15', guest)],
    );
    const page = await open();

    await openForm(page);
    await fillGuest(page, '鈴木一郎', '090-1111-1111');

    expect(bodyOf(fetch.mock.calls[2])).toEqual({
        date: '2027-01-15',
        start_time: '09:30',
        guest_name: '鈴木一郎',
        guest_phone: '090-1111-1111',
    });
    expect(page.get('[role=status]').text()).toContain('鈴木一郎 さんの電話予約を入れました。');
});

test.each([
    ['会員の 田中太郎 さんで登録する', { user_id: 5 }],
    ['会員でない人として登録する', { guest_name: '田中', guest_phone: '09012345678' }],
])('電話番号が会員と同じなら、登録する前に「%s」を選べる', async (button, person) => {
    const fetch = stubApi(
        [200, day('2027-01-15')],
        [200, { data: [owner] }],
        [201, reserved],
        [200, day('2027-01-15', reserved.data)],
    );
    const page = await open();

    await openForm(page);
    await fillGuest(page, '田中', '09012345678');
    expect(page.get('section [role=alert]').text()).toContain('会員の番号と同じです');
    expect(fetch).toHaveBeenCalledTimes(2);

    await click(page, button);

    expect(bodyOf(fetch.mock.calls[2])).toEqual({
        date: '2027-01-15',
        start_time: '09:30',
        ...person,
    });
});

test('入力の間違いなら、理由を表示して入力した内容を残す', async () => {
    stubApi(
        [200, day('2027-01-15')],
        [200, { data: [] }],
        [422, { errors: { guest_phone: ['電話番号が正しくありません。'] } }],
        [200, day('2027-01-15')],
    );
    const page = await open();

    await openForm(page);
    await fillGuest(page, '鈴木一郎', '090');

    expect(page.get('section [role=alert]').text()).toBe('電話番号が正しくありません。');
    expect((page.get('#guest-name').element as HTMLInputElement).value).toBe('鈴木一郎');
});

test('先にほかの予約が入ったら、理由と新しい予約表を表示する', async () => {
    stubApi(
        [200, day('2027-01-15')],
        [200, { data: [] }],
        [409, { errors: { start_time: ['その枠は埋まりました。'] } }],
        [200, day('2027-01-15', member)],
    );
    const page = await open();

    await openForm(page);
    await fillGuest(page, '鈴木一郎', '090-2222-2222');

    expect(page.find('section').exists()).toBe(false);
    expect(page.get('[role=alert]').text()).toBe('その枠は埋まりました。');
    expect(rows(page)[1]).toContain('山田花子');
});
