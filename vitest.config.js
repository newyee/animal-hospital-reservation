import vue from '@vitejs/plugin-vue';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

// 画面のテストの設定。Laravel とつなぐ処理は要らないので、vite.config.js とは分ける
export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) },
    },
    test: {
        // ブラウザの代わりに jsdom（画面の部品をまねるライブラリ）を使う
        environment: 'jsdom',
        include: ['resources/js/**/*.test.ts'],
        restoreMocks: true,
        unstubGlobals: true,
    },
});
