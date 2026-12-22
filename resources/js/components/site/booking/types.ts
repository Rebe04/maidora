/** A bookable service as the wizard offers it. */
export interface BookingService {
    id: number;
    slug: string;
    title: string;
    asksFrequency: boolean;
    /** The hours that can be booked, in minutes: the minimum, then every half hour. */
    hours: number[];
    /** Minutes suggested for a home, keyed `bedrooms|bathrooms`. */
    suggested: Record<string, number>;
    /** Cents added to every new booking; null while prices are hidden. */
    fee: number | null;
    /** Cents without the fee, keyed `minutes|frequency` (booked time plus extras); empty while prices are hidden. */
    prices: Record<string, number>;
}

/** What the booking wizard offers (`App\Content\PublicPages::bookingWizard()`). */
export interface BookingWizardData {
    services: BookingService[];
    /** `minutes` is the time each extra adds (and is charged for). */
    extras: { id: number; name: string; description: string | null; minutes: number }[];
    bedrooms: string[];
    bathrooms: string[];
    frequencies: { value: string; label: string }[];
    windows: { key: string; label: string }[];
    /** The weekdays customers can choose (ISO, 1 = Monday), besides "Any day". */
    days: number[];
    /** The first and last days a customer can ask to start on. */
    firstDay: string;
    lastDay: string;
    terms: string;
}

/** "Any day", or a weekday (ISO, 1 = Monday). */
export type PreferredDay = 'any' | number;

/** Everything the wizard sends (`StoreBookingRequest`). */
export type BookingForm = {
    suburb: string;
    service_id: number | null;
    frequency: string;
    bedrooms: string;
    bathrooms: string;
    /** The hours booked, in minutes; null books the time suggested for the home. */
    minutes: number | null;
    extras: number[];
    /** Cleans a week (1–5), for a weekly clean; 1 otherwise. */
    visits_per_week: number;
    /** The days that suit them: `['any']`, or weekdays. */
    days: PreferredDay[];
    window_key: string;
    /** As soon as possible, or from `start_date`. */
    start: 'asap' | 'date';
    start_date: string;
    name: string;
    email: string;
    phone: string;
    line1: string;
    line2: string;
    postcode: string;
    access_instructions: string;
    parking: string;
    pets: string;
    customer_notes: string;
    accept_terms: boolean;
    website: string;
};

/** The clean as chosen: hours booked and planned (minutes), and the price with the fee in it (cents). */
export interface WizardQuote {
    booked: number;
    minutes: number;
    price: number | null;
    fee: number | null;
}

/** Planned lengths go up in quarter hours (`App\Bookings\BookingQuote::STEP_MINUTES`). */
const PLANNING_STEP = 15;

/**
 * The price of the clean as chosen, looked up in the service's table (no formula here), with the
 * length booked and planned. Null price while prices are hidden or for a time the table doesn't have.
 */
export function quoteFor(
    service: BookingService | undefined,
    form: Pick<BookingForm, 'bedrooms' | 'bathrooms' | 'minutes' | 'extras'>,
    frequency: string,
    extras: BookingWizardData['extras'],
): WizardQuote {
    const booked = form.minutes ?? service?.suggested[`${form.bedrooms}|${form.bathrooms}`] ?? 0;
    const added = extras.filter((extra) => form.extras.includes(extra.id)).reduce((sum, extra) => sum + extra.minutes, 0);
    const minutes = Math.max(PLANNING_STEP, Math.ceil((booked + added) / PLANNING_STEP) * PLANNING_STEP);
    const price = service?.prices[`${minutes}|${frequency}`];

    return { booked, minutes, price: price === undefined || service?.fee == null ? null : price + service.fee, fee: service?.fee ?? null };
}

const dayFormat = new Intl.DateTimeFormat('en-AU', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });

/** "Tuesday 3 November" for a "2026-11-03" day. */
export const longDay = (date: string) => dayFormat.format(new Date(`${date}T00:00:00Z`));

export const WEEKDAY_NAMES = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

/** The most cleans a week a customer can ask for. */
export const MAX_VISITS_PER_WEEK = 5;

/** Cleans a week that count: only a weekly clean has more than one. */
export const visitsPerWeek = (form: Pick<BookingForm, 'visits_per_week'>, frequency: string) =>
    frequency === 'weekly' ? Math.min(MAX_VISITS_PER_WEEK, Math.max(1, Math.round(form.visits_per_week) || 1)) : 1;

/** "Any day", or "Mon, Wed": the days that suit the customer, in words. */
export const daysLabel = (days: PreferredDay[]) =>
    days.includes('any')
        ? 'Any day'
        : days
              .filter((day): day is number => typeof day === 'number')
              .sort((a, b) => a - b)
              .map((day) => WEEKDAY_NAMES[day - 1])
              .join(', ');

/** "As soon as possible", or "From Tuesday 3 November". */
export const startLabel = (form: Pick<BookingForm, 'start' | 'start_date'>) =>
    form.start === 'date' ? (form.start_date ? `From ${longDay(form.start_date)}` : null) : 'As soon as possible';
