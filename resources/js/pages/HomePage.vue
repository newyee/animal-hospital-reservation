<script setup lang="ts">
import { RouterLink } from 'vue-router';
</script>

<template>
    <main class="mx-auto max-w-2xl px-4 py-16 text-center">
        <h1 class="text-2xl font-bold">動物病院の診察予約</h1>
        <p class="mt-4 text-gray-600">ただいま準備中です。</p>
        <RouterLink :to="{ name: 'login' }" class="mt-8 inline-block text-blue-700 underline">
            ログイン
        </RouterLink>
    </main>
</template>
