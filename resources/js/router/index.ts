import { createRouter, createWebHistory } from 'vue-router';
import HomePage from '@/pages/HomePage.vue';
import NotFoundPage from '@/pages/NotFoundPage.vue';

// URL と画面の対応表。画面の一覧は docs/spec.md の 3 章を参照
export default createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', name: 'home', component: HomePage },
        // どれにも当てはまらない URL
        { path: '/:pathMatch(.*)*', name: 'not-found', component: NotFoundPage },
    ],
});
