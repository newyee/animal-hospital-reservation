import { api } from './client';
import type { Slot } from './reservations';

/** スタッフが見る予約。だれの予約かが入っている */
export interface StaffReservation {
    id: number;
    name: string;
    phone: string;
    source: 'web' | 'phone';
    can_cancel: boolean;
}

export interface DaySchedule {
    date: string;
    slots: (Slot & { reservation: StaffReservation | null })[];
}

/** 日付を省くと、サーバーの時刻での今日 */
export async function fetchDaySchedule(date?: string): Promise<DaySchedule> {
    const query = date ? `?date=${encodeURIComponent(date)}` : '';

    return (await api.get<{ data: DaySchedule }>(`/api/admin/reservations${query}`)).data;
}

/** 登録済みの飼い主 */
export interface Owner {
    id: number;
    name: string;
    phone: string;
}

/** API が 1 回に返す飼い主の数の上限 */
export const OWNER_SEARCH_LIMIT = 20;

/** 名前か電話番号の一部で探す。名前や番号が URL に残らないように、POST で送る */
export async function searchOwners(keyword: string): Promise<Owner[]> {
    return (await api.post<{ data: Owner[] }>('/api/admin/owners/search', { keyword })).data;
}

/** 電話予約をする人。会員か、会員でない人の名前と電話番号 */
export type Person = { user_id: number } | { guest_name: string; guest_phone: string };

export async function createReservationByStaff(
    date: string,
    startTime: string,
    person: Person,
): Promise<StaffReservation> {
    const body = { date, start_time: startTime, ...person };

    return (await api.post<{ data: StaffReservation }>('/api/admin/reservations', body)).data;
}

export function cancelReservationByStaff(id: number): Promise<void> {
    return api.delete(`/api/admin/reservations/${id}`);
}
