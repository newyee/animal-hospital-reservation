import { type Mock, vi } from 'vitest';

type Reply = [status: number, body?: unknown];

/**
 * 本物の API の代わりに、決めた順番で返事をする fetch を用意する。
 * 用意した数より多く呼ばれたら失敗にして、余計な通信に気づけるようにする。
 */
export function stubApi(...replies: Reply[]): Mock<typeof fetch> {
    const mock = vi.fn<typeof fetch>(async () => {
        const reply = replies.shift();
        if (!reply) {
            throw new Error('用意した数より多く API が呼ばれた');
        }
        const [status, body] = reply;

        return new Response(body === undefined ? null : JSON.stringify(body), { status });
    });
    vi.stubGlobal('fetch', mock);

    return mock;
}

export const owner = { data: { name: '山田花子', role: 'owner' } };
export const staff = { data: { name: '佐藤', role: 'staff' } };
