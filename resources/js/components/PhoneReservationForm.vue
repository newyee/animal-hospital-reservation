<script setup lang="ts">
import { onMounted, ref, useTemplateRef, watch } from 'vue';
import {
    OWNER_SEARCH_LIMIT,
    type Owner,
    type Person,
    createReservationByStaff,
    searchOwners,
} from '@/api/admin';
import { messagesOf } from '@/api/client';

const props = defineProps<{ date: string; startTime: string }>();
const emit = defineEmits<{
    registered: [name: string];
    failed: [messages: string[]];
    close: [];
    /** 送信の始まりと終わり。親の画面は、その間に日付を変えられないようにする */
    sending: [value: boolean];
}>();

const sending = ref(false);
watch(sending, (value) => emit('sending', value), { flush: 'sync' });

const type = ref<'member' | 'guest'>('member');
const errors = ref<string[]>([]);

/** 会員を探す */
const keyword = ref('');
const found = ref<Owner[] | null>(null);
const selected = ref<Owner | null>(null);

/** 会員でない人 */
const name = ref('');
const phone = ref('');
/** 入力した電話番号と同じ番号の会員。いれば、どちらで登録するかをスタッフが選ぶ */
const samePhone = ref<Owner[]>([]);

const keywordInput = useTemplateRef('keywordInput');
onMounted(() => keywordInput.value?.focus());

watch(type, () => (errors.value = []));
watch(phone, () => (samePhone.value = []));

const digitsOf = (value: string) => value.normalize('NFKC').replace(/\D/g, '');

/** 送信中にして action を実行する。失敗したら理由を表示し、false を返す */
async function send(action: () => Promise<void>, fallback: string): Promise<boolean> {
    if (sending.value) return false;
    sending.value = true;
    errors.value = [];

    try {
        await action();

        return true;
    } catch (error) {
        errors.value = messagesOf(error, fallback);

        return false;
    } finally {
        sending.value = false;
    }
}

async function search() {
    found.value = null;
    selected.value = null;

    await send(async () => {
        found.value = await searchOwners(keyword.value);
    }, '会員を探せませんでした。もう一度お試しください。');
}

async function register(person: Person) {
    if (sending.value) return;
    let reservedName = '';

    const succeeded = await send(async () => {
        reservedName = (await createReservationByStaff(props.date, props.startTime, person)).name;
    }, '登録できませんでした。もう一度お試しください。');

    // 知らせると親がこの入力欄を閉じることがあるので、送信中を終えてから知らせる
    if (succeeded) emit('registered', reservedName);
    else emit('failed', errors.value);
}

const registerMember = (owner: Owner) => register({ user_id: owner.id });
const registerGuest = () => register({ guest_name: name.value, guest_phone: phone.value });

/** 会員だと気づかずに登録すると、本人の予約の一覧に出ないので、先に同じ番号の会員を探す */
async function submitGuest() {
    if (sending.value) return;
    const digits = digitsOf(phone.value);

    if (digits) {
        await send(async () => {
            const owners = await searchOwners(digits);
            samePhone.value = owners.filter((owner) => digitsOf(owner.phone) === digits);
        }, '会員の電話番号と比べられませんでした。もう一度お試しください。');
    }

    if (!errors.value.length && !samePhone.value.length) {
        await registerGuest();
    }
}
</script>

<template>
    <section
        :aria-label="`${startTime} の電話予約`"
        class="max-w-xl space-y-4 rounded border border-blue-300 bg-blue-50 p-4 whitespace-normal"
    >
        <fieldset :disabled="sending">
            <legend class="font-medium">{{ startTime }} に電話予約を入れる</legend>
            <div class="mt-2 flex flex-wrap gap-4">
                <label><input v-model="type" type="radio" value="member" /> 会員</label>
                <label>
                    <input v-model="type" type="radio" value="guest" /> 会員でない人（初診など）
                </label>
            </div>
        </fieldset>

        <ul v-if="errors.length" role="alert" class="rounded bg-red-50 p-3 text-red-800">
            <li v-for="message in errors" :key="message">{{ message }}</li>
        </ul>

        <template v-if="type === 'member'">
            <form novalidate @submit.prevent="search">
                <label for="keyword" class="block font-medium">名前か電話番号の一部</label>
                <div class="mt-1 flex gap-2">
                    <input
                        id="keyword"
                        ref="keywordInput"
                        v-model="keyword"
                        type="text"
                        autocomplete="off"
                        class="w-full min-w-0 rounded border border-gray-400 bg-white px-3 py-2"
                    />
                    <button
                        type="submit"
                        :disabled="sending"
                        class="shrink-0 rounded border border-blue-700 bg-white px-4 py-2 text-blue-800 disabled:opacity-60"
                    >
                        探す
                    </button>
                </div>
            </form>

            <div v-if="found" role="status">
                <p v-if="!found.length">
                    見つかりませんでした。漢字が違うときは、電話番号でも探せます。
                </p>
                <p v-else-if="found.length >= OWNER_SEARCH_LIMIT">
                    {{ OWNER_SEARCH_LIMIT }}
                    件まで表示しています。いなければ、もう少し詳しく入力してください。
                </p>
            </div>
            <fieldset v-if="found?.length" :disabled="sending">
                <legend class="font-medium">予約する人</legend>
                <ul class="mt-1 max-h-60 space-y-1 overflow-y-auto">
                    <li v-for="owner in found" :key="owner.id">
                        <label>
                            <input v-model="selected" type="radio" name="owner" :value="owner" />
                            {{ owner.name }}（{{ owner.phone }}）
                        </label>
                    </li>
                </ul>
            </fieldset>

            <button
                type="button"
                :disabled="sending || !selected"
                class="rounded bg-blue-700 px-4 py-2 font-medium text-white hover:bg-blue-800 disabled:opacity-60"
                @click="selected && registerMember(selected)"
            >
                登録する
            </button>
        </template>

        <form v-else class="space-y-4" novalidate @submit.prevent="submitGuest">
            <div>
                <label for="guest-name" class="block font-medium">名前</label>
                <input
                    id="guest-name"
                    v-model="name"
                    type="text"
                    autocomplete="off"
                    :disabled="sending"
                    class="mt-1 w-full rounded border border-gray-400 bg-white px-3 py-2"
                />
            </div>
            <div>
                <label for="guest-phone" class="block font-medium">電話番号</label>
                <input
                    id="guest-phone"
                    v-model="phone"
                    type="tel"
                    autocomplete="off"
                    :disabled="sending"
                    class="mt-1 w-full rounded border border-gray-400 bg-white px-3 py-2"
                />
            </div>

            <div
                v-if="samePhone.length"
                role="alert"
                class="rounded bg-amber-50 p-3 text-amber-900"
            >
                <p>この電話番号は、会員の番号と同じです。どちらで登録しますか？</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button
                        v-for="owner in samePhone"
                        :key="owner.id"
                        type="button"
                        :disabled="sending"
                        class="rounded bg-blue-700 px-3 py-2 text-white hover:bg-blue-800 disabled:opacity-60"
                        @click="registerMember(owner)"
                    >
                        会員の {{ owner.name }} さんで登録する
                    </button>
                    <button
                        type="button"
                        :disabled="sending"
                        class="rounded border border-gray-400 bg-white px-3 py-2 disabled:opacity-60"
                        @click="registerGuest"
                    >
                        会員でない人として登録する
                    </button>
                </div>
            </div>
            <button
                v-else
                type="submit"
                :disabled="sending"
                class="rounded bg-blue-700 px-4 py-2 font-medium text-white hover:bg-blue-800 disabled:opacity-60"
            >
                登録する
            </button>
        </form>

        <button type="button" :disabled="sending" class="block underline" @click="emit('close')">
            やめる
        </button>
    </section>
</template>
