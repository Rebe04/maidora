import { useQuoteHref } from '@/components/site/use-site-navigation';
import { usePrefersReducedMotion } from '@/hooks/use-media-query';
import { cn } from '@/lib/utils';
import { type PricesContent } from '@/types/content';
import { type PublicPrices, type Service } from '@/types/site';
import { m, useSpring, useTransform } from 'motion/react';
import { useEffect, useId, useState } from 'react';
import { bookingHref, useOnlineBooking } from './booking/links';
import { hours, money } from './format';
import { prefillQuote } from './quote-events';
import { SiteButton, Sparkle } from './ui';

/** The quote form's values, so the choice carries straight into it. */
const FREQUENCIES = [
    { value: 'weekly', label: 'Weekly' },
    { value: 'fortnightly', label: 'Fortnightly' },
    { value: 'once', label: 'One-off' },
];

/** Where the hours start, when the service allows it: a typical home. */
const START_MINUTES = 180;

/** A row of pill-shaped native radios: arrow keys, labels and screen readers work as usual. */
function ChoiceGroup({
    legend,
    options,
    value,
    onChange,
}: {
    legend: string;
    options: { value: string; label: string }[];
    value: string;
    onChange: (value: string) => void;
}) {
    const name = useId();

    return (
        <fieldset>
            <legend className="text-ink text-sm font-semibold">{legend}</legend>
            <div className="mt-3 flex flex-wrap gap-2">
                {options.map((option) => (
                    <label key={option.value} className="relative">
                        <input
                            type="radio"
                            name={name}
                            value={option.value}
                            checked={value === option.value}
                            onChange={() => onChange(option.value)}
                            className="peer sr-only"
                        />
                        <span
                            className={cn(
                                'peer-focus-visible:ring-teal flex h-11 min-w-11 cursor-pointer items-center justify-center rounded-full border px-4 text-sm font-medium transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2',
                                value === option.value
                                    ? 'border-teal-deep bg-teal-deep text-white'
                                    : 'border-line bg-paper text-ink hover:border-teal/60',
                            )}
                        >
                            {option.label}
                        </span>
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

/** The price in cents, counting smoothly to each new amount in whole dollars (instantly with reduced motion). */
function AnimatedAmount({ amount }: { amount: number }) {
    const reduceMotion = usePrefersReducedMotion();
    const spring = useSpring(amount, { stiffness: 140, damping: 22 });
    const text = useTransform(spring, (latest) => money(Math.abs(latest - amount) < 1 ? amount : Math.round(latest / 100) * 100));

    useEffect(() => {
        if (reduceMotion) spring.jump(amount);
        else spring.set(amount);
    }, [amount, reduceMotion, spring]);

    return <m.span aria-hidden="true">{text}</m.span>;
}

/**
 * E10: pick a service, how many hours and (for recurring services) how often,
 * and see the price. It only looks the amount up in the table the server
 * worked out (`App\Content\PriceEstimator`); the quote button carries the
 * service and frequency into the quote form, "Book this clean" the hours too.
 */
export default function PriceEstimator({
    services,
    prices,
    content,
}: {
    services: Service[];
    prices: PublicPrices;
    content: PricesContent['estimator'];
}) {
    const priced = services.filter((service) => prices.services[service.slug]);
    const [slug, setSlug] = useState(priced[0]?.slug ?? '');
    const [minutes, setMinutes] = useState(START_MINUTES);
    const [frequency, setFrequency] = useState('fortnightly');
    const booking = useOnlineBooking();
    const quoteHref = useQuoteHref();
    const hoursId = useId();

    const service = priced.find((item) => item.slug === slug) ?? priced[0];
    if (!service) return null;

    const { table, rateCard } = prices.services[service.slug];
    // The hours offered are the table's: from the service's minimum, every half hour.
    const options = Object.keys(table)
        .filter((key) => key.endsWith('|once'))
        .map((key) => Number(key.split('|')[0]));
    const booked = Math.min(Math.max(minutes, options[0]), options[options.length - 1]);
    const often = service.asksFrequency ? frequency : 'once';
    const amount = table[`${booked}|${often}`];
    const discount = often === 'weekly' ? prices.discounts.weekly : often === 'fortnightly' ? prices.discounts.fortnightly : 0;

    return (
        <div className="grid gap-8 lg:grid-cols-12 lg:gap-10">
            <div className="space-y-7 lg:col-span-7">
                <ChoiceGroup
                    legend={content.service_label}
                    options={priced.map((item) => ({ value: item.slug, label: item.shortTitle }))}
                    value={service.slug}
                    onChange={setSlug}
                />
                <div>
                    <div className="flex items-baseline justify-between gap-4">
                        <label htmlFor={hoursId} className="text-ink text-sm font-semibold">
                            {content.hours_label}
                        </label>
                        <span className="font-display text-ink text-2xl tabular-nums" aria-hidden="true">
                            {hours(booked)}
                        </span>
                    </div>
                    <input
                        id={hoursId}
                        type="range"
                        min={options[0]}
                        max={options[options.length - 1]}
                        step={30}
                        value={booked}
                        aria-valuetext={hours(booked)}
                        onChange={(event) => setMinutes(Number(event.target.value))}
                        className="accent-teal-deep mt-4 h-11 w-full cursor-pointer"
                    />
                    <p className="text-ink-soft mt-1 text-sm">{rateCard}</p>
                </div>
                {service.asksFrequency && (
                    <ChoiceGroup legend={content.frequency_label} options={FREQUENCIES} value={frequency} onChange={setFrequency} />
                )}
            </div>

            <div className="bg-teal-night text-linen relative overflow-hidden rounded-[2rem] p-8 sm:p-10 lg:col-span-5 lg:self-start">
                <Sparkle aria-hidden="true" className="absolute -top-10 -right-10 size-44 text-white/[0.06]" />
                <p className="text-mint relative text-xs font-semibold tracking-[0.18em] uppercase">{content.result_label}</p>
                <p className="font-display relative mt-3 text-[clamp(3.4rem,7vw,5rem)] leading-none text-white">
                    {/* A combination missing from the table (never expected) shows a dash rather than a wrong number. */}
                    {amount !== undefined ? <AnimatedAmount amount={amount} /> : <span aria-hidden="true">—</span>}
                </p>
                {/* Read out once per change, without the counting animation. */}
                <p className="sr-only" aria-live="polite">
                    {amount !== undefined ? `${content.result_label} ${money(amount)}` : ''}
                </p>
                {discount > 0 && (
                    <p className="bg-mint/15 text-mint relative mt-5 inline-flex rounded-full px-3 py-1 text-xs font-semibold">
                        {content.saving_label} ({discount}%)
                    </p>
                )}
                <p className="text-linen/75 relative mt-5 text-sm leading-relaxed">{content.note}</p>
                <SiteButton
                    href={quoteHref}
                    inertia={quoteHref.startsWith('/')}
                    variant="light"
                    className="relative mt-7"
                    // The quote form only asks weekly or fortnightly; a one-off visit leaves it unset.
                    onClick={() => prefillQuote({ service: service.slug, frequency: often === 'once' ? '' : often })}
                >
                    {content.cta}
                </SiteButton>
                {booking.bookable(service.slug) && (
                    <SiteButton
                        href={bookingHref({ service: service.slug, frequency: often, minutes: String(booked) })}
                        inertia
                        variant="outline-light"
                        arrow={false}
                        className="relative mt-3 sm:mt-7 sm:ml-3"
                    >
                        Book this clean
                    </SiteButton>
                )}
            </div>
        </div>
    );
}
