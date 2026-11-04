import { type Service } from '@/types/site';
import { usePage } from '@inertiajs/react';

/** Choices carried into the booking wizard from another page (the Prices estimator, a service page). */
export interface BookingPrefill {
    service?: string;
    frequency?: string;
    /** The hours to book, in minutes. */
    minutes?: string;
}

/** `/book`, with the choices in its query string (read back by the wizard). */
export function bookingHref(prefill: BookingPrefill = {}): string {
    const params = new URLSearchParams(Object.entries(prefill).filter((entry): entry is [string, string] => Boolean(entry[1])));
    const query = params.toString();

    return query ? `/book?${query}` : '/book';
}

/**
 * Whether "Book online" links should show: online booking is on and (for a service) it can be
 * booked online. Every public page shares `onlineBooking` and the services.
 */
export function useOnlineBooking(): { enabled: boolean; bookable: (slug: string) => boolean } {
    const { onlineBooking, services } = usePage<{ onlineBooking?: boolean; services?: Service[] }>().props;
    const bookable = (slug: string) => Boolean(onlineBooking && services?.some((service) => service.slug === slug && service.bookable));

    return { enabled: Boolean(onlineBooking && services?.some((service) => service.bookable)), bookable };
}
