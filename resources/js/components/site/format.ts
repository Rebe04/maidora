/** Amounts and times as the public pages show them. Prices arrive in cents, times in minutes. */

/** "$80", or "$82.50" when there are cents. */
export const money = (cents: number) =>
    new Intl.NumberFormat('en-AU', { style: 'currency', currency: 'AUD', minimumFractionDigits: cents % 100 ? 2 : 0 }).format(cents / 100);

/** "3 h 30 min". */
export function duration(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return [hours ? `${hours} h` : '', rest ? `${rest} min` : ''].filter(Boolean).join(' ');
}

/** "1 hour", "2.5 hours": the hours choices. */
export const hours = (minutes: number) => `${minutes / 60} ${minutes === 60 ? 'hour' : 'hours'}`;
