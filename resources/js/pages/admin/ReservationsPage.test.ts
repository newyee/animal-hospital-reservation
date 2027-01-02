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
        '09:00 / 空き',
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
    expect(rows(page)[1]).toBe('09:30 / 空き');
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
