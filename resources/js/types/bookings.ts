/** Shapes of the admin's booking screens, as the booking and customer controllers send them. */

export type BookingStatus = 'pending' | 'confirmed' | 'completed' | 'declined' | 'cancelled' | 'no_show';

export interface CrewRef {
    id: number;
    name: string;
    color: string;
}

export interface BookingWindow {
    key: string;
    label: string;
    start: string;
    end: string;
}

export interface BookingRow {
    id: number;
    reference: string;
    customerName: string;
    suburb: string;
    service: string;
    startsAt: string;
    windowLabel: string;
    crew: CrewRef | null;
    status: BookingStatus;
    statusLabel: string;
    needsAttention: boolean;
    attentionReason: string | null;
    /** A website request not arranged yet: its day and time are only a placeholder. */
    isRequest: boolean;
    /** Cents: the final price, or the price booked. */
    price: number | null;
    priceIsFinal: boolean;
    source: string;
}

export interface BookingExtra {
    id: number;
    name: string;
    minutes: number;
}

export interface BookingDetail extends BookingRow {
    endsAt: string;
    customer: { id: number; name: string; email: string; phone: string | null };
    address: { id: number; oneLine: string; accessInstructions: string | null; parking: string | null; pets: string | null; mapsUrl: string };
    serviceId: number | null;
    bedrooms: string;
    bathrooms: string;
    frequency: string;
    frequencyLabel: string;
    extras: BookingExtra[];
    durationMinutes: number;
    /** The hours its service can be booked for, in minutes (empty once the service is deleted). */
    hourOptions: number[];
    /** Cents, booking fee included. */
    priceEstimate: number | null;
    /** Cents of the price that are the booking fee. */
    bookingFee: number;
    priceFinal: number | null;
    customerNotes: string | null;
    cancelReason: string | null;
    cancelledBy: string | null;
    series: { id: number; frequency: string; status: string } | null;
    quoteId: number | null;
    /** What the customer asked for on the website (null for the office's bookings). */
    preferences: { label: string; value: string }[] | null;
    visitsPerWeek: number;
    /** A weekly clean wanted more than once a week: another day can be added. */
    canAddDay: boolean;
    /** The other days of the week already added for it. */
    addedDays: { id: number; reference: string }[];
    history: { id: number; text: string; at: string }[];
}

/** What a day looks like for a job of a given length (admin availability endpoint). */
export interface Availability {
    /** Cents, booking fee included. */
    price: number | null;
    /** Cents of the price that are the booking fee. */
    fee: number;
    /** The length planned: hours booked plus extras. */
    minutes: number;
    /** The hours a home like this usually needs (extras aside). */
    suggested: number;
    windows: (BookingWindow & { free: boolean })[];
    crews: {
        id: number;
        name: string;
        color: string;
        hours: { start: string; end: string } | null;
        jobs: { start: string; end: string; customer: string }[];
    }[];
}

export interface CustomerOption {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    addresses: { id: number; oneLine: string }[];
}

/** When a job happens, as the add and move forms hold it. `crew_id` is "" for no team. */
export type ScheduleValue = {
    date: string;
    mode: 'window' | 'exact';
    window_key: string;
    start_time: string;
    crew_id: string;
};
