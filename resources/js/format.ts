const dateFormat = new Intl.DateTimeFormat('ja-JP', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    weekday: 'short',
    timeZone: 'UTC',
});

/** 2027-01-04 を「2027年1月4日(月)」にする。PC の時差で日付がずれないように、UTC で読んで UTC で表示する */
export function formatDate(date: string): string {
    return dateFormat.format(new Date(`${date}T00:00:00Z`));
}
