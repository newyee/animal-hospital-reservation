<script setup lang="ts">
import { nextTick, ref, useTemplateRef } from 'vue';
import {
    type DaySchedule,
    type StaffReservation,
    cancelReservationByStaff,
    fetchDaySchedule,
} from '@/api/admin';
import { messagesOf } from '@/api/client';
import { slotStatusLabels } from '@/api/reservations';
import AppHeader from '@/components/AppHeader.vue';
import PhoneReservationForm from '@/components/PhoneReservationForm.vue';
import { addDays, formatDate } from '@/format';

const date = ref('');
const schedule = ref<DaySchedule | null>(null);
const loading = ref(false);
const loadErrors = ref<string[]>([]);

/** 登録とキャンセルの結果 */
const notice = ref('');
const errors = ref<string[]>([]);
const sending = ref(false);
const result = useTemplateRef('result');

/** 「キャンセルしますか？」を表示している予約 */
const confirmingId = ref<number | null>(null);

/** 電話予約の入力欄を開いている枠 */
const addingTime = ref<string | null>(null);

const sourceLabels: Record<StaffReservation['source'], string> = { web: 'Web', phone: '電話' };

let lastRequest = 0;

async function load() {
    const request = ++lastRequest;
    loading.value = true;
    loadErrors.value = [];
    confirmingId.value = null;
    addingTime.value = null;

    try {
        const loaded = await fetchDaySchedule(date.value);
        // 続けて日付を変えたとき、前の日付の結果が遅れて届いても表示しない
        if (request !== lastRequest) return;
        schedule.value = loaded;
        date.value = loaded.date;
    } catch (error) {
        if (request !== lastRequest) return;
        loadErrors.value = messagesOf(error, '予約表を読み込めませんでした。');
    }
    loading.value = false;
}

function show(newDate: string) {
    // 日付を消しただけのときは、選び直すのを待つ
    if (!newDate) return;

    date.value = newDate;
    notice.value = '';
    errors.value = [];
    void load();
}

async function cancel(startTime: string, reservation: StaffReservation) {
    if (sending.value) return;
    sending.value = true;
    notice.value = '';
    errors.value = [];

    try {
        await cancelReservationByStaff(reservation.id);
        notice.value = `${formatDate(date.value)} ${startTime} の ${reservation.name} さんの予約をキャンセルしました。`;
    } catch (error) {
        errors.value = messagesOf(error, 'キャンセルできませんでした。もう一度お試しください。');
    }
    // 失敗したときも、飼い主が先にキャンセルした予約などを最新の状態にする
    await load();
    sending.value = false;
    await focusResult();
}

async function focusResult() {
    await nextTick();
    result.value?.focus();
}

function openForm(startTime: string) {
    notice.value = '';
    errors.value = [];
    confirmingId.value = null;
    addingTime.value = startTime;
}

async function onRegistered(startTime: string, name: string) {
    notice.value = `${formatDate(date.value)} ${startTime} に ${name} さんの電話予約を入れました。`;
    await load();
    await focusResult();
}

/** 登録に失敗したら、予約表を新しくする。枠がまだ空いていれば、入力した内容は残す */
async function onFailed(startTime: string, messages: string[]) {
    const request = ++lastRequest;

    try {
        const loaded = await fetchDaySchedule(date.value);
        if (request !== lastRequest) return;
        schedule.value = loaded;
    } catch {
        // 理由は入力欄に表示しているので、今の予約表のまま続ける
        return;
    }

    const slot = schedule.value.slots.find((s) => s.start_time === startTime);
    if (slot?.status !== 'available') {
        addingTime.value = null;
        errors.value = messages;
        await focusResult();
    }
}

void load();
</script>

<template>
    <AppHeader />
    <main class="mx-auto max-w-4xl px-4 py-8">
        <h1 class="text-2xl font-bold">予約表</h1>

        <div ref="result" tabindex="-1" class="outline-none">
            <p v-if="notice" role="status" class="mt-4 rounded bg-green-50 p-3 text-green-900">
                {{ notice }}
            </p>
            <ul v-if="errors.length" role="alert" class="mt-4 rounded bg-red-50 p-3 text-red-800">
                <li v-for="message in errors" :key="message">{{ message }}</li>
            </ul>
        </div>

        <div v-if="date" class="mt-6 flex flex-wrap items-end gap-3">
            <button
                type="button"
                :disabled="sending"
                class="rounded border border-gray-400 px-3 py-2"
                @click="show(addDays(date, -1))"
            >
                前の日
            </button>
            <div>
                <label for="date" class="block font-medium">日付</label>
                <input
                    id="date"
                    type="date"
                    :value="date"
                    :disabled="sending"
                    class="mt-1 rounded border border-gray-400 px-3 py-2"
                    @change="show(($event.target as HTMLInputElement).value)"
                />
            </div>
            <button
                type="button"
                :disabled="sending"
                class="rounded border border-gray-400 px-3 py-2"
                @click="show(addDays(date, 1))"
            >
                次の日
            </button>
        </div>

        <p v-if="loading" class="mt-6 text-gray-600">読み込んでいます…</p>
        <div v-else-if="loadErrors.length" role="alert" class="mt-6 text-red-800">
            <p v-for="message in loadErrors" :key="message">{{ message }}</p>
            <button type="button" class="mt-2 underline" @click="load">もう一度読み込む</button>
        </div>
        <div v-else-if="schedule" class="mt-6 overflow-x-auto">
            <table class="w-full text-left whitespace-nowrap">
                <caption class="mb-2 text-left font-medium">
                    {{
                        formatDate(schedule.date)
                    }}
                </caption>
                <thead class="border-b border-gray-300 text-sm text-gray-600">
                    <tr>
                        <th scope="col" class="py-2 pr-4">時間</th>
                        <th scope="col" class="py-2 pr-4">予約</th>
                        <th scope="col" class="py-2 pr-4">電話番号</th>
                        <th scope="col" class="py-2 pr-4">受付</th>
                        <th scope="col" class="py-2"><span class="sr-only">操作</span></th>
                    </tr>
                </thead>
                <tbody
                    v-for="{ start_time, status, reservation } in schedule.slots"
                    :key="start_time"
                    class="border-b border-gray-200"
                >
                    <tr>
                        <th scope="row" class="py-3 pr-4 font-medium">{{ start_time }}</th>
                        <template v-if="reservation">
                            <td class="py-3 pr-4">{{ reservation.name }}</td>
                            <td class="py-3 pr-4">
                                <a :href="`tel:${reservation.phone}`" class="underline">
                                    {{ reservation.phone }}
                                </a>
                            </td>
                            <td class="py-3 pr-4">{{ sourceLabels[reservation.source] }}</td>
                            <td class="py-3 text-right">
                                <span v-if="!reservation.can_cancel" class="text-gray-500">
                                    終了
                                </span>
                                <span
                                    v-else-if="confirmingId === reservation.id"
                                    class="inline-flex items-center gap-3"
                                >
                                    キャンセルしますか？
                                    <button
                                        type="button"
                                        :disabled="sending"
                                        class="rounded bg-red-700 px-3 py-1 text-white hover:bg-red-800 disabled:opacity-60"
                                        @click="cancel(start_time, reservation)"
                                    >
                                        キャンセルする
                                    </button>
                                    <button
                                        type="button"
                                        class="underline"
                                        @click="confirmingId = null"
                                    >
                                        やめる
                                    </button>
                                </span>
                                <button
                                    v-else
                                    type="button"
                                    class="text-red-700 underline"
                                    @click="confirmingId = reservation.id"
                                >
                                    キャンセル
                                </button>
                            </td>
                        </template>
                        <template v-else>
                            <td colspan="3" class="py-3 pr-4 text-gray-500">
                                {{ slotStatusLabels[status] }}
                            </td>
                            <td class="py-3 text-right">
                                <button
                                    v-if="status === 'available' && addingTime !== start_time"
                                    type="button"
                                    :disabled="sending"
                                    :aria-label="`${start_time} に電話予約を入れる`"
                                    class="text-blue-800 underline"
                                    @click="openForm(start_time)"
                                >
                                    電話予約を入れる
                                </button>
                            </td>
                        </template>
                    </tr>
                    <tr v-if="addingTime === start_time">
                        <td colspan="5" class="pb-4">
                            <PhoneReservationForm
                                :date="schedule.date"
                                :start-time="start_time"
                                @registered="onRegistered(start_time, $event)"
                                @failed="onFailed(start_time, $event)"
                                @sending="sending = $event"
                                @close="addingTime = null"
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </main>
</template>
