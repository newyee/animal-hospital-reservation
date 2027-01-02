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

export function cancelReservationByStaff(id: number): Promise<void> {
    return api.delete(`/api/admin/reservations/${id}`);
}
