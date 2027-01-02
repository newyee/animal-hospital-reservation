import { api } from './client';

export type SlotStatus = 'available' | 'reserved' | 'past' | 'closed';

export const slotStatusLabels: Record<SlotStatus, string> = {
    available: '空き',
    reserved: '埋まり',
    past: '受付終了',
    closed: '休診',
};

export interface Slot {
    start_time: string;
    status: SlotStatus;
}

/** 1 日分の空き状況。日付は 2027-01-04、時刻は 09:00 の形 */
export interface Availability {
    date: string;
    first_date: string;
    last_date: string;
    slots: Slot[];
}

export interface Reservation {
    id: number;
    date: string;
    start_time: string;
    can_cancel: boolean;
}

/** 日付を省くと、サーバーの時刻での今日 */
export async function fetchAvailability(date?: string): Promise<Availability> {
    const query = date ? `?date=${encodeURIComponent(date)}` : '';

    return (await api.get<{ data: Availability }>(`/api/availability${query}`)).data;
}

export async function fetchReservations(): Promise<Reservation[]> {
    return (await api.get<{ data: Reservation[] }>('/api/reservations')).data;
}

export async function createReservation(date: string, startTime: string): Promise<Reservation> {
    const body = { date, start_time: startTime };

    return (await api.post<{ data: Reservation }>('/api/reservations', body)).data;
}

export function cancelReservation(id: number): Promise<void> {
    return api.delete(`/api/reservations/${id}`);
}
