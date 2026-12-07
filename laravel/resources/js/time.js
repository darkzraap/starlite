// Jam dinding di zona waktu tertentu (WIB/WITA/WIT), format HH:MM:SS.
export function zonedTime(tz) {
    return new Intl.DateTimeFormat('en-GB', { timeZone: tz, hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }).format(new Date());
}
