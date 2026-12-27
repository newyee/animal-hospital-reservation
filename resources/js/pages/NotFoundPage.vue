<script setup lang="ts">
import { RouterLink } from 'vue-router';
</script>

<template>
    <main class="mx-auto max-w-2xl px-4 py-16 text-center">
        <h1 class="text-2xl font-bold">ページが見つかりません</h1>
        <p class="mt-4 text-gray-600">URL が間違っているか、ページがなくなった可能性があります。</p>
        <RouterLink :to="{ name: 'home' }" class="mt-8 inline-block text-blue-700 underline">
            トップへ戻る
        </RouterLink>
    </main>
</template>
