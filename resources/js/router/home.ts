import type { RouteLocationRaw } from 'vue-router';
import type { Role } from '@/stores/auth';

/** 種類ごとの、ログインしたあとに最初に開く画面 */
export function homeFor(role: Role): RouteLocationRaw {
    return { name: role === 'staff' ? 'admin-reservations' : 'reservation' };
}
