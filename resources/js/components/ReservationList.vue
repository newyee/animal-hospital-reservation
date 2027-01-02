<script setup lang="ts">
import { ref } from 'vue';
import type { Reservation } from '@/api/reservations';
import { formatDate } from '@/format';

defineProps<{ reservations: Reservation[]; canceling: boolean }>();
const emit = defineEmits<{ cancel: [reservation: Reservation] }>();

/** 「キャンセルしますか？」を表示している予約 */
const confirmingId = ref<number | null>(null);

function confirm(reservation: Reservation) {
    confirmingId.value = null;
    emit('cancel', reservation);
}
</script>

<template>
    <p v-if="!reservations.length" class="text-gray-600">予約はありません。</p>
    <ul v-else class="divide-y divide-gray-200 border-y border-gray-200">
        <li
            v-for="reservation in reservations"
            :key="reservation.id"
            class="flex flex-wrap items-center justify-between gap-3 py-3"
        >
            <span :class="{ 'text-gray-500': !reservation.can_cancel }">
                {{ formatDate(reservation.date) }} {{ reservation.start_time }}
            </span>

            <span v-if="!reservation.can_cancel" class="text-sm text-gray-500">終了</span>
            <span
                v-else-if="confirmingId === reservation.id"
                class="flex flex-wrap items-center gap-3"
            >
                この予約をキャンセルしますか？
                <button
                    type="button"
                    class="rounded bg-red-700 px-3 py-1 text-white hover:bg-red-800"
                    @click="confirm(reservation)"
                >
                    キャンセルする
                </button>
                <button type="button" class="underline" @click="confirmingId = null">やめる</button>
            </span>
            <button
                v-else
                type="button"
                :disabled="canceling"
                class="text-red-700 underline disabled:opacity-60"
                @click="confirmingId = reservation.id"
            >
                キャンセル
            </button>
        </li>
    </ul>
</template>
