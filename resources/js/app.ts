import { createPinia } from 'pinia';
import { createApp } from 'vue';
import { createWebHistory } from 'vue-router';
import { setUnauthorizedHandler } from '@/api/client';
import { useAuthStore } from '@/stores/auth';
import App from './App.vue';
import { createAppRouter } from './router';

const pinia = createPinia();
const router = createAppRouter(createWebHistory());

// 操作の途中でログインが切れていたら、ログイン画面に移動する
setUnauthorizedHandler(() => {
    if (useAuthStore(pinia).expire()) {
        void router.push({ name: 'login' });
    }
});

createApp(App).use(pinia).use(router).mount('#app');
