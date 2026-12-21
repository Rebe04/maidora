import { duration, money } from '@/components/site/format';
import { type BookingForm, type BookingWizardData, daysLabel, startLabel, type WizardQuote } from './types';

/** What's been chosen so far, with the price (announced politely when it changes). */
export function BookingSummary({ form, wizard, quote }: { form: BookingForm; wizard: BookingWizardData; quote: WizardQuote }) {
    const service = wizard.services.find((option) => option.id === form.service_id);
    const extras = wizard.extras.filter((extra) => form.extras.includes(extra.id));
    const window = wizard.windows.find((option) => option.key === form.window_key);
    const frequency = wizard.frequencies.find((option) => option.value === form.frequency);

    const rows: [string, string | null][] = [
        ['Service', service?.title ?? null],
        ['How often', service?.asksFrequency ? (frequency?.label ?? null) : null],
        ['Home', `${form.bedrooms} bed · ${form.bathrooms} bath`],
        ['Hours', quote.booked ? duration(quote.booked) : null],
        ['Extras', extras.length ? extras.map((extra) => extra.name).join(', ') : null],
        ['Days', form.days.length ? daysLabel(form.days) : null],
        ['Arrival', window?.label ?? null],
        ['Start', startLabel(form)],
        ['Suburb', form.suburb || null],
    ];

    return (
        <aside className="bg-teal-night text-linen rounded-[2rem] p-6 sm:p-7">
            <h2 className="font-display text-2xl text-white">Your clean</h2>
            <dl className="mt-5 space-y-3 text-sm">
                {rows
                    .filter((row): row is [string, string] => row[1] !== null)
                    .map(([label, value]) => (
                        <div key={label} className="flex justify-between gap-4">
                            <dt className="text-linen/65">{label}</dt>
                            <dd className="text-right font-medium text-white">{value}</dd>
                        </div>
                    ))}
            </dl>
            <div className="mt-6 border-t border-white/15 pt-5" aria-live="polite">
                {quote.price !== null ? (
                    <>
                        <p className="text-linen/65 text-xs font-semibold tracking-[0.16em] uppercase">Price</p>
                        <p className="font-display mt-1 text-4xl text-white tabular-nums">{money(quote.price)}</p>
                        {quote.fee ? <p className="text-linen/65 mt-1 text-sm">Includes the {money(quote.fee)} booking fee.</p> : null}
                    </>
                ) : (
                    <p className="text-linen/80 text-sm">We confirm the price with your booking.</p>
                )}
                {quote.minutes > 0 && <p className="text-linen/65 mt-2 text-sm">{duration(quote.minutes)} of cleaning, charged per cleaner-hour.</p>}
            </div>
        </aside>
    );
}
