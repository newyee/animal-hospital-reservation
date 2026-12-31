<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const router = useRouter();
const failed = ref(false);

async function logout() {
    failed.value = false;
    try {
        await auth.logout();
    } catch {
        failed.value = true;
        return;
    }
    await router.push({ name: 'login' });
}
</script>

<template>
    <header class="border-b border-gray-200">
        <div class="mx-auto flex max-w-4xl items-center justify-between gap-4 px-4 py-3">
            <span class="min-w-0 truncate">{{ auth.user?.name }} さん</span>
            <button type="button" class="shrink-0 text-blue-700 underline" @click="logout">
                ログアウト
            </button>
        </div>
        <p v-if="failed" role="alert" class="bg-red-50 px-4 py-2 text-center text-red-800">
            ログアウトできませんでした。もう一度お試しください。
        </p>
    </header>
</template>
