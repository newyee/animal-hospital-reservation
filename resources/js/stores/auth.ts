import { defineStore } from 'pinia';
import { ref } from 'vue';
import { api, ApiError } from '@/api/client';

export type Role = 'owner' | 'staff';

export interface User {
    name: string;
    role: Role;
}

/**
 * 誰がログインしているか。どの画面からも使う。
 * 画面の出し分けのためのもので、データを守っているのは API 側の確認。
 */
export const useAuthStore = defineStore('auth', () => {
    const user = ref<User | null>(null);
    /** 時間がたってログインが切れたか。ログイン画面の案内に使う */
    const expired = ref(false);
    let loaded = false;

    /** 画面を開いたとき（再読み込みを含む）に 1 回だけ、誰がログインしているかを API に聞く */
    async function load(): Promise<void> {
        if (loaded) {
            return;
        }
        try {
            user.value = (await api.get<{ data: User }>('/api/user')).data;
        } catch (error) {
            // 401 は「ログインしていない」という正しい答え。それ以外は本当の失敗
            if (!(error instanceof ApiError && error.status === 401)) {
                throw error;
            }
        }
        loaded = true;
    }

    async function login(email: string, password: string): Promise<User> {
        const { data } = await api.post<{ data: User }>('/api/login', { email, password });
        user.value = data;
        expired.value = false;
        loaded = true;

        return data;
    }

    async function logout(): Promise<void> {
        try {
            await api.post('/api/logout');
        } catch (error) {
            // すでにログインが切れていたら、ログアウトできたのと同じ
            if (!(error instanceof ApiError && error.status === 401)) {
                throw error;
            }
        }
        user.value = null;
        expired.value = false;
    }

    /** API から 401 が返ったときに呼ぶ。ログイン中だったなら、切れたことを記録して true を返す */
    function expire(): boolean {
        if (!user.value) {
            return false;
        }
        user.value = null;
        expired.value = true;

        return true;
    }

    return { user, expired, load, login, logout, expire };
});
