<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { ApiError } from '@/api/client';
import { homeFor } from '@/router/home';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const router = useRouter();

const email = ref('');
const password = ref('');
const errors = ref<string[]>([]);
const sending = ref(false);

async function submit() {
    if (sending.value) {
        return;
    }
    sending.value = true;
    errors.value = [];

    try {
        const user = await auth.login(email.value, password.value);
        await router.push(homeFor(user.role));
    } catch (error) {
        const messages = error instanceof ApiError ? error.messages : [];
        errors.value = messages.length
            ? messages
            : ['ログインできませんでした。時間をおいて、もう一度お試しください。'];
        password.value = '';
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <main class="mx-auto max-w-sm px-4 py-16">
        <h1 class="text-center text-2xl font-bold">ログイン</h1>

        <p v-if="auth.expired" role="status" class="mt-6 rounded bg-amber-50 p-3 text-amber-900">
            時間がたったため、ログアウトしました。もう一度ログインしてください。
        </p>

        <!-- 入力の確認は API に任せ、メッセージを日本語でそろえる（novalidate） -->
        <form class="mt-6 space-y-4" novalidate @submit.prevent="submit">
            <ul v-if="errors.length" role="alert" class="rounded bg-red-50 p-3 text-red-800">
                <li v-for="message in errors" :key="message">{{ message }}</li>
            </ul>

            <div>
                <label for="email" class="block font-medium">メールアドレス</label>
                <input
                    id="email"
                    v-model="email"
                    type="email"
                    autocomplete="username"
                    class="mt-1 w-full rounded border border-gray-400 px-3 py-2"
                />
            </div>

            <div>
                <label for="password" class="block font-medium">パスワード</label>
                <input
                    id="password"
                    v-model="password"
                    type="password"
                    autocomplete="current-password"
                    class="mt-1 w-full rounded border border-gray-400 px-3 py-2"
                />
            </div>

            <button
                type="submit"
                :disabled="sending"
                class="w-full rounded bg-blue-700 px-4 py-2 font-medium text-white hover:bg-blue-800 disabled:opacity-60"
            >
                {{ sending ? 'ログインしています…' : 'ログイン' }}
            </button>
        </form>
    </main>
</template>
