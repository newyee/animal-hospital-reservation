import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
        }),
        vue(),
        tailwindcss(),
    ],
    server: {
        // コンテナの外（PC のブラウザ）から接続できるようにする
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        hmr: { host: 'localhost' },
        watch: {
            // Windows のフォルダの変更はコンテナに通知されないので、定期的に見に行く
            usePolling: true,
            interval: 500,
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
