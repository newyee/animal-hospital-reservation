<script setup lang="ts">
import type { Slot, SlotStatus } from '@/api/reservations';

defineProps<{ slots: Slot[]; disabled: boolean }>();

/** 選んでいる開始時刻。選んでいなければ null */
const selected = defineModel<string | null>({ required: true });

const labels: Record<SlotStatus, string> = {
    available: '空き',
    reserved: '埋まり',
    past: '受付終了',
    closed: '休診',
};
</script>

<template>
    <ul class="grid grid-cols-3 gap-2 sm:grid-cols-5">
        <li v-for="slot in slots" :key="slot.start_time">
            <button
                type="button"
                :disabled="disabled || slot.status !== 'available'"
                :aria-pressed="selected === slot.start_time"
                class="w-full rounded border px-2 py-2 text-center"
                :class="[
                    selected === slot.start_time
                        ? 'border-blue-700 bg-blue-700 text-white'
                        : slot.status === 'available'
                          ? 'border-blue-700 text-blue-800 enabled:hover:bg-blue-50 disabled:border-gray-300 disabled:text-gray-600'
                          : 'border-gray-200 bg-gray-100 text-gray-500',
                ]"
                @click="selected = slot.start_time"
            >
                <span class="block font-medium">{{ slot.start_time }}</span>
                <span class="block text-sm">{{ labels[slot.status] }}</span>
            </button>
        </li>
    </ul>
</template>
