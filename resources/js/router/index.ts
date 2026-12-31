import { createRouter, type RouterHistory } from 'vue-router';
import AdminReservationsPage from '@/pages/admin/ReservationsPage.vue';
import ForbiddenPage from '@/pages/ForbiddenPage.vue';
import HomePage from '@/pages/HomePage.vue';
import LoadErrorPage from '@/pages/LoadErrorPage.vue';
import LoginPage from '@/pages/LoginPage.vue';
import NotFoundPage from '@/pages/NotFoundPage.vue';
import ReservationPage from '@/pages/ReservationPage.vue';
import { type Role, useAuthStore } from '@/stores/auth';
import { homeFor } from './home';

declare module 'vue-router' {
    interface RouteMeta {
        /** この種類の会員だけが見られる */
        role?: Role;
        /** ログインしていない人だけが見られる */
        guestOnly?: boolean;
    }
}

// URL と画面の対応表。画面の一覧は docs/spec.md の 3 章を参照
export function createAppRouter(history: RouterHistory) {
    const router = createRouter({
        history,
        routes: [
            { path: '/', name: 'home', component: HomePage },
            { path: '/login', name: 'login', component: LoginPage, meta: { guestOnly: true } },
            {
                path: '/reservation',
                name: 'reservation',
                component: ReservationPage,
                meta: { role: 'owner' },
            },
            {
                path: '/admin/reservations',
                name: 'admin-reservations',
                component: AdminReservationsPage,
                meta: { role: 'staff' },
            },
            // どれにも当てはまらない URL
            { path: '/:path(.*)*', name: 'not-found', component: NotFoundPage },
            // 下の 2 つは、URL を変えずに画面だけを差し替えるときに名前で呼ぶ
            { path: '/:path(.*)*', name: 'forbidden', component: ForbiddenPage },
            { path: '/:path(.*)*', name: 'load-error', component: LoadErrorPage },
        ],
    });

    // 画面を開く前に、見てよい人かを確かめる
    router.beforeEach(async (to) => {
        const { role, guestOnly } = to.meta;
        if (!role && !guestOnly) {
            return true;
        }

        const keepUrl = {
            params: { path: to.path.slice(1).split('/') },
            query: to.query,
            hash: to.hash,
        };

        const auth = useAuthStore();
        try {
            await auth.load();
        } catch {
            return { name: 'load-error', ...keepUrl };
        }

        if (guestOnly) {
            return auth.user ? homeFor(auth.user.role) : true;
        }
        if (!auth.user) {
            return { name: 'login' };
        }

        return auth.user.role === role ? true : { name: 'forbidden', ...keepUrl };
    });

    return router;
}
