<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef } from 'vue';
import { messagesOf } from '@/api/client';
import {
    type Availability,
    type Reservation,
    cancelReservation,
    createReservation,
    fetchAvailability,
    fetchReservations,
} from '@/api/reservations';
import AppHeader from '@/components/AppHeader.vue';
import ReservationList from '@/components/ReservationList.vue';
import SlotPicker from '@/components/SlotPicker.vue';
import { formatDate } from '@/format';

const availability = ref<Availability | null>(null);
const availabilityErrors = ref<string[]>([]);
const loadingAvailability = ref(false);
const date = ref('');
const startTime = ref<string | null>(null);

const reservations = ref<Reservation[] | null>(null);
const reservationsErrors = ref<string[]>([]);

/** 予約やキャンセルの結果 */
const notice = ref('');
const errors = ref<string[]>([]);
const sending = ref(false);
const result = useTemplateRef('result');

// 予約は 1 人 1 件まで。キャンセルできる予約があるなら、まだ来ていない予約を持っている
const hasUpcoming = computed(() => reservations.value?.some((r) => r.can_cancel) ?? false);

let lastRequest = 0;

async function loadAvailability() {
    const request = ++lastRequest;
    loadingAvailability.value = true;
    availabilityErrors.value = [];
    startTime.value = null;

    try {
        const result = await fetchAvailability(date.value);
        // 続けて日付を変えたとき、前の日付の結果が遅れて届いても表示しない
        if (request !== lastRequest) return;
        availability.value = result;
        date.value = result.date;
    } catch (error) {
        if (request !== lastRequest) return;
        availabilityErrors.value = messagesOf(error, '空き状況を読み込めませんでした。');
    }
    loadingAvailability.value = false;
}

async function loadReservations() {
    reservationsErrors.value = [];
    try {
        reservations.value = await fetchReservations();
    } catch (error) {
        reservationsErrors.value = messagesOf(error, '予約の一覧を読み込めませんでした。');
    }
}

function changeDate(event: Event) {
    const value = (event.target as HTMLInputElement).value;
    // 日付を消しただけのときは、選び直すのを待つ
    if (!value) return;

    date.value = value;
    notice.value = '';
    errors.value = [];
    void loadAvailability();
}

/** 結果のメッセージは画面の上のほうにあるので、見える位置まで動かし、読み上げソフトにも伝える */
async function showResult() {
    await nextTick();
    result.value?.focus();
}

async function reserve() {
    if (!startTime.value || sending.value) return;
    sending.value = true;
    notice.value = '';
    errors.value = [];

    try {
        const reserved = await createReservation(date.value, startTime.value);
        notice.value = `${formatDate(reserved.date)} ${reserved.start_time} に予約しました。`;
    } catch (error) {
        errors.value = messagesOf(error, '予約できませんでした。もう一度お試しください。');
    }
    // 失敗したときも、ほかの人に取られた枠などを最新の状態にする
    await Promise.all([loadAvailability(), loadReservations()]);
    sending.value = false;
    await showResult();
}

async function cancel(reservation: Reservation) {
    if (sending.value) return;
    sending.value = true;
    notice.value = '';
    errors.value = [];

    try {
        await cancelReservation(reservation.id);
        notice.value = `${formatDate(reservation.date)} ${reservation.start_time} の予約をキャンセルしました。`;
    } catch (error) {
        errors.value = messagesOf(error, 'キャンセルできませんでした。もう一度お試しください。');
    }
    // 失敗したときも、開始時刻を過ぎた予約などを最新の状態にする
    await Promise.all([loadAvailability(), loadReservations()]);
    sending.value = false;
    await showResult();
}

void loadAvailability();
void loadReservations();
</script>

<template>
    <AppHeader />
    <main class="mx-auto max-w-4xl px-4 py-8">
        <h1 class="text-2xl font-bold">予約</h1>

        <div ref="result" tabindex="-1" class="outline-none">
            <p v-if="notice" role="status" class="mt-4 rounded bg-green-50 p-3 text-green-900">
                {{ notice }}
            </p>
            <ul v-if="errors.length" role="alert" class="mt-4 rounded bg-red-50 p-3 text-red-800">
                <li v-for="message in errors" :key="message">{{ message }}</li>
            </ul>
        </div>

        <section aria-labelledby="my-reservations" class="mt-8">
            <h2 id="my-reservations" class="text-xl font-bold">あなたの予約</h2>
            <div class="mt-3">
                <div v-if="reservationsErrors.length" role="alert" class="text-red-800">
                    <p v-for="message in reservationsErrors" :key="message">{{ message }}</p>
                    <button type="button" class="mt-2 underline" @click="loadReservations">
                        もう一度読み込む
                    </button>
                </div>
                <!-- 読み直しに失敗しても、前に読み込めた一覧は消さない -->
                <ReservationList
                    v-if="reservations"
                    :reservations="reservations"
                    :canceling="sending"
                    @cancel="cancel"
                />
                <p v-else-if="!reservationsErrors.length" class="text-gray-600">
                    読み込んでいます…
                </p>
            </div>
        </section>

        <section aria-labelledby="availability" class="mt-10">
            <h2 id="availability" class="text-xl font-bold">空き状況</h2>
            <p v-if="hasUpcoming" class="mt-3 rounded bg-amber-50 p-3 text-amber-900">
                予約は 1 人 1 件までです。別の日時にするには、今の予約をキャンセルしてください。
            </p>

            <div v-if="availability" class="mt-3">
                <label for="date" class="block font-medium">日付</label>
                <input
                    id="date"
                    type="date"
                    :value="date"
                    :min="availability.first_date"
                    :max="availability.last_date"
                    :disabled="sending"
                    class="mt-1 rounded border border-gray-400 px-3 py-2"
                    @change="changeDate"
                />
            </div>

            <div class="mt-4">
                <p v-if="loadingAvailability" class="text-gray-600">読み込んでいます…</p>
                <div v-else-if="availabilityErrors.length" role="alert" class="text-red-800">
                    <p v-for="message in availabilityErrors" :key="message">{{ message }}</p>
                    <button type="button" class="mt-2 underline" @click="loadAvailability">
                        もう一度読み込む
                    </button>
                </div>
                <template v-else-if="availability">
                    <p class="mb-2 font-medium">{{ formatDate(availability.date) }}</p>
                    <SlotPicker
                        v-model="startTime"
                        :slots="availability.slots"
                        :disabled="sending || hasUpcoming"
                    />
                    <!-- 枠の一覧が長くても見えるように、画面の下に固定する -->
                    <div
                        v-if="startTime"
                        class="sticky bottom-0 mt-4 border-t border-gray-200 bg-white py-4"
                    >
                        <button
                            type="button"
                            :disabled="sending"
                            class="w-full rounded bg-blue-700 px-4 py-3 font-medium text-white hover:bg-blue-800 disabled:opacity-60 sm:w-auto"
                            @click="reserve"
                        >
                            {{
                                sending
                                    ? '予約しています…'
                                    : `${formatDate(date)} ${startTime} に予約する`
                            }}
                        </button>
                    </div>
                </template>
            </div>
        </section>
    </main>
</template>
