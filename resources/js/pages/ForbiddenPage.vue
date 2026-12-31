<script setup lang="ts">
import { RouterLink } from 'vue-router';
import AppHeader from '@/components/AppHeader.vue';
import { homeFor } from '@/router/home';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
</script>

<template>
    <AppHeader />
    <main class="mx-auto max-w-2xl px-4 py-16 text-center">
        <h1 class="text-2xl font-bold">この画面を見る権限がありません</h1>
        <RouterLink
            v-if="auth.user"
            :to="homeFor(auth.user.role)"
            class="mt-8 inline-block text-blue-700 underline"
        >
            自分の画面へ戻る
        </RouterLink>
    </main>
</template>
