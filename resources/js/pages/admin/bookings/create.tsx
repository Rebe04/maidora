import { ConflictNotice } from '@/components/admin/bookings/conflicts';
import { SchedulePicker } from '@/components/admin/bookings/schedule-picker';
import { formatMinutes, todayInAdelaide } from '@/components/admin/bookings/shared';
import { Field, FormSection } from '@/components/admin/form-section';
import { formatMoney } from '@/components/admin/inbox/format';
import { BackLink } from '@/components/admin/inbox/record';
import { PageHeader } from '@/components/admin/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type Availability, type BookingWindow, type CrewRef, type CustomerOption } from '@/types/bookings';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle, Search, X } from 'lucide-react';
import { type FormEventHandler, useEffect, useState } from 'react';

interface CreateBookingProps {
    prefill: {
        quoteId: number | null;
        customer: CustomerOption | null;
        name: string | null;
        email: string | null;
        phone: string | null;
        suburb: string | null;
        serviceId: number | null;
        bedrooms: string | null;
        bathrooms: string | null;
        frequency: string | null;
        date: string | null;
        price: number | null;
        notes: string | null;
    };
    /** `hours`: the times that can be booked, in minutes. */
    services: { id: number; title: string; is_bookable: boolean; asks_frequency: boolean; is_published: boolean; hours: number[] }[];
    extras: { id: number; name: string; duration_minutes: number }[];
    crews: CrewRef[];
    windows: BookingWindow[];
    bedrooms: string[];
    bathrooms: string[];
    frequencies: { value: string; label: string }[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Bookings', href: '/admin/bookings' },
    { title: 'Add booking', href: '/admin/bookings/create' },
];

const SELECT = 'border-input bg-paper text-ink h-10 w-full rounded-md border px-3 text-sm';

/** Search existing customers by name, email or phone. */
function CustomerSearch({ onPick }: { onPick: (customer: CustomerOption) => void }) {
    const [term, setTerm] = useState('');
    const [results, setResults] = useState<CustomerOption[]>([]);

    useEffect(() => {
        if (term.trim().length < 2) {
            setResults([]);
            return;
        }
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(`${route('admin.customers.lookup')}?q=${encodeURIComponent(term)}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            })
                .then((response) => (response.ok ? (response.json() as Promise<CustomerOption[]>) : []))
                .then(setResults)
                .catch(() => undefined);
        }, 250);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [term]);

    return (
        <div className="sm:col-span-2">
            <label className="relative block">
                <span className="text-ink text-sm font-medium">Find a customer</span>
                <Search aria-hidden="true" className="text-ink-soft pointer-events-none absolute bottom-3 left-3 size-4" />
                <Input
                    type="search"
                    value={term}
                    onChange={(event) => setTerm(event.target.value)}
                    placeholder="Name, email or phone"
                    className="mt-2 pl-9"
                />
            </label>
            {results.length > 0 && (
                <ul className="border-line bg-paper divide-line mt-2 divide-y rounded-2xl border">
                    {results.map((customer) => (
                        <li key={customer.id}>
                            <button
                                type="button"
                                onClick={() => {
                                    onPick(customer);
                                    setTerm('');
                                }}
                                className="hover:bg-linen w-full cursor-pointer px-4 py-3 text-left text-sm"
                            >
                                <span className="text-ink block font-semibold">{customer.name}</span>
                                <span className="text-ink-soft block break-words">
                                    {customer.email}
                                    {customer.phone && ` · ${customer.phone}`}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <p className="text-ink-soft mt-2 text-xs">Or enter a new customer below.</p>
        </div>
    );
}

export default function CreateBooking({ prefill, services, extras, crews, windows, bedrooms, bathrooms, frequencies }: CreateBookingProps) {
    const [customer, setCustomer] = useState<CustomerOption | null>(prefill.customer);
    const [availability, setAvailability] = useState<Availability | null>(null);
    const { data, setData, post, processing, errors, transform, clearErrors } = useForm({
        quote_request_id: prefill.quoteId,
        customer_id: prefill.customer?.id ?? null,
        name: prefill.name ?? '',
        email: prefill.email ?? '',
        phone: prefill.phone ?? '',
        address_id: prefill.customer?.addresses[0]?.id ?? null,
        line1: '',
        line2: '',
        suburb: prefill.suburb ?? '',
        postcode: '',
        access_instructions: '',
        parking: '',
        pets: '',
        service_id: prefill.serviceId
            ? String(prefill.serviceId)
            : String(services.find((service) => service.is_bookable)?.id ?? services[0]?.id ?? ''),
        bedrooms: prefill.bedrooms ?? '3',
        bathrooms: prefill.bathrooms ?? '2',
        frequency: prefill.frequency ?? 'once',
        repeat: false as boolean,
        // The hours booked, in minutes; null books the time suggested for the home.
        minutes: null as number | null,
        extras: [] as number[],
        date: prefill.date ?? todayInAdelaide(),
        mode: 'window' as 'window' | 'exact',
        window_key: windows[0]?.key ?? '',
        start_time: '09:00',
        crew_id: '',
        override: false as boolean,
        status: 'confirmed',
        price: prefill.price === null ? '' : String(prefill.price),
        customer_notes: prefill.notes ?? '',
        crew_note: '',
        notify: true as boolean,
    });
    const fieldErrors = errors as Partial<Record<string, string>>;
    // A clash found for what was sent: once the job or its time changes, "Book anyway" would skip checks nobody saw.
    useEffect(
        () => clearErrors('conflicts' as keyof typeof data),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [
            data.date,
            data.mode,
            data.window_key,
            data.start_time,
            data.crew_id,
            data.service_id,
            data.bedrooms,
            data.bathrooms,
            data.minutes,
            data.extras,
        ],
    );
    const newAddress = data.address_id === null;
    const hourOptions = services.find((service) => String(service.id) === data.service_id)?.hours ?? [];

    const pick = (picked: CustomerOption | null) => {
        setCustomer(picked);
        // A known customer is used as they are: typed details mustn't block the form from out of sight.
        setData((current) => ({
            ...current,
            customer_id: picked?.id ?? null,
            address_id: picked?.addresses[0]?.id ?? null,
            ...(picked ? { name: '', email: '', phone: '' } : {}),
        }));
    };

    const send = (override: boolean) => {
        transform((form) => ({
            ...form,
            override,
            crew_id: form.crew_id === '' ? null : Number(form.crew_id),
            price: form.price === '' ? null : form.price,
            service_id: Number(form.service_id),
        }));
        post(route('admin.bookings.store'), { preserveScroll: 'errors' });
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        send(false);
    };

    const toggleExtra = (id: number) =>
        setData('extras', data.extras.includes(id) ? data.extras.filter((extra) => extra !== id) : [...data.extras, id]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Add booking" />

            <form onSubmit={submit} className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <BackLink href={route('admin.bookings.index')} label="Bookings" />
                <div className="mt-4">
                    <PageHeader
                        eyebrow="Bookings"
                        title="Add booking"
                        description={
                            prefill.quoteId
                                ? 'From a quote request: check the details, then choose a time.'
                                : 'A booking taken by phone or in person.'
                        }
                    />
                </div>

                <div className="border-line bg-paper mt-8 rounded-[1.5rem] border px-6 sm:px-8">
                    <FormSection title="Customer" description="Someone who has booked before, or a new customer.">
                        {customer ? (
                            <div className="bg-linen flex items-start justify-between gap-3 rounded-2xl p-4 sm:col-span-2">
                                <div className="min-w-0 text-sm">
                                    <p className="text-ink font-semibold">{customer.name}</p>
                                    <p className="text-ink-soft break-words">
                                        {customer.email}
                                        {customer.phone && ` · ${customer.phone}`}
                                    </p>
                                </div>
                                <Button type="button" variant="ghost" size="sm" onClick={() => pick(null)} aria-label="Choose another customer">
                                    <X />
                                </Button>
                            </div>
                        ) : (
                            <>
                                <CustomerSearch onPick={pick} />
                                <Field id="booking-name" label="Name" error={errors.name}>
                                    <Input id="booking-name" value={data.name} onChange={(event) => setData('name', event.target.value)} />
                                </Field>
                                <Field
                                    id="booking-email"
                                    label="Email"
                                    error={errors.email}
                                    hint="If someone already booked with this email, they’re used as they are."
                                >
                                    <Input
                                        id="booking-email"
                                        type="email"
                                        value={data.email}
                                        onChange={(event) => setData('email', event.target.value)}
                                    />
                                </Field>
                                <Field id="booking-phone" label="Phone" error={errors.phone}>
                                    <Input
                                        id="booking-phone"
                                        type="tel"
                                        value={data.phone}
                                        onChange={(event) => setData('phone', event.target.value)}
                                    />
                                </Field>
                            </>
                        )}
                    </FormSection>

                    <FormSection title="Address" description="Where the clean is. Access details are only shown to the team.">
                        {customer && customer.addresses.length > 0 && (
                            <fieldset className="sm:col-span-2">
                                <legend className="sr-only">Address</legend>
                                <div className="space-y-2">
                                    {customer.addresses.map((address) => (
                                        <label
                                            key={address.id}
                                            className="border-line flex cursor-pointer items-center gap-3 rounded-2xl border p-3 text-sm"
                                        >
                                            <input
                                                type="radio"
                                                name="address"
                                                checked={data.address_id === address.id}
                                                onChange={() => setData('address_id', address.id)}
                                                className="accent-teal-deep"
                                            />
                                            <span className="text-ink break-words">{address.oneLine}</span>
                                        </label>
                                    ))}
                                    <label className="border-line flex cursor-pointer items-center gap-3 rounded-2xl border p-3 text-sm">
                                        <input
                                            type="radio"
                                            name="address"
                                            checked={newAddress}
                                            onChange={() => setData('address_id', null)}
                                            className="accent-teal-deep"
                                        />
                                        <span className="text-ink">A new address</span>
                                    </label>
                                </div>
                                {errors.address_id && <p className="mt-1.5 text-sm text-red-700">{errors.address_id}</p>}
                            </fieldset>
                        )}
                        {newAddress && (
                            <>
                                <Field id="booking-line1" label="Street address" error={errors.line1} wide>
                                    <Input id="booking-line1" value={data.line1} onChange={(event) => setData('line1', event.target.value)} />
                                </Field>
                                <Field id="booking-line2" label="Unit, building (optional)" error={errors.line2}>
                                    <Input id="booking-line2" value={data.line2} onChange={(event) => setData('line2', event.target.value)} />
                                </Field>
                                <Field id="booking-suburb" label="Suburb" error={errors.suburb}>
                                    <Input id="booking-suburb" value={data.suburb} onChange={(event) => setData('suburb', event.target.value)} />
                                </Field>
                                <Field id="booking-postcode" label="Postcode" error={errors.postcode}>
                                    <Input
                                        id="booking-postcode"
                                        inputMode="numeric"
                                        value={data.postcode}
                                        onChange={(event) => setData('postcode', event.target.value)}
                                    />
                                </Field>
                                <Field
                                    id="booking-access"
                                    label="Getting in"
                                    error={errors.access_instructions}
                                    hint="Key safe code, alarm, gate…"
                                    wide
                                >
                                    <Textarea
                                        id="booking-access"
                                        rows={2}
                                        value={data.access_instructions}
                                        onChange={(event) => setData('access_instructions', event.target.value)}
                                    />
                                </Field>
                                <Field id="booking-parking" label="Parking" error={errors.parking}>
                                    <Input id="booking-parking" value={data.parking} onChange={(event) => setData('parking', event.target.value)} />
                                </Field>
                                <Field id="booking-pets" label="Pets" error={errors.pets}>
                                    <Input id="booking-pets" value={data.pets} onChange={(event) => setData('pets', event.target.value)} />
                                </Field>
                            </>
                        )}
                    </FormSection>

                    <FormSection
                        title="The clean"
                        description="Its price and length come from the hours booked and the extras, at the service’s hourly rate."
                    >
                        <Field id="booking-service" label="Service" error={errors.service_id} wide>
                            <select
                                id="booking-service"
                                value={data.service_id}
                                // Another service has its own minimum: back to the suggested hours.
                                onChange={(event) => setData((current) => ({ ...current, service_id: event.target.value, minutes: null }))}
                                className={SELECT}
                            >
                                {services.map((service) => (
                                    <option key={service.id} value={service.id}>
                                        {service.title}
                                        {!service.is_bookable ? ' (not bookable online)' : ''}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field id="booking-bedrooms" label="Bedrooms" error={errors.bedrooms}>
                            <select
                                id="booking-bedrooms"
                                value={data.bedrooms}
                                onChange={(event) => setData('bedrooms', event.target.value)}
                                className={SELECT}
                            >
                                {bedrooms.map((option) => (
                                    <option key={option}>{option}</option>
                                ))}
                            </select>
                        </Field>
                        <Field id="booking-bathrooms" label="Bathrooms" error={errors.bathrooms}>
                            <select
                                id="booking-bathrooms"
                                value={data.bathrooms}
                                onChange={(event) => setData('bathrooms', event.target.value)}
                                className={SELECT}
                            >
                                {bathrooms.map((option) => (
                                    <option key={option}>{option}</option>
                                ))}
                            </select>
                        </Field>
                        <Field id="booking-frequency" label="How often" error={errors.frequency}>
                            <select
                                id="booking-frequency"
                                value={data.frequency}
                                onChange={(event) => setData('frequency', event.target.value)}
                                className={SELECT}
                            >
                                {frequencies.map((option) => (
                                    <option key={option.value} value={option.value}>
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field id="booking-minutes" label="Hours" error={fieldErrors.minutes} hint="Per cleaner. Extras add their own time.">
                            <select
                                id="booking-minutes"
                                value={data.minutes ?? ''}
                                onChange={(event) => setData('minutes', event.target.value === '' ? null : Number(event.target.value))}
                                className={SELECT}
                            >
                                <option value="">Suggested for the home{availability ? ` (${formatMinutes(availability.suggested)})` : ''}</option>
                                {hourOptions.map((minutes) => (
                                    <option key={minutes} value={minutes}>
                                        {formatMinutes(minutes)}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        {data.frequency !== 'once' && (
                            <label className="flex items-start gap-2.5 self-end pb-2 text-sm">
                                <Checkbox checked={data.repeat} onCheckedChange={(value) => setData('repeat', value === true)} className="mt-0.5" />
                                <span>
                                    <span className="text-ink block font-medium">Plan the next visits too</span>
                                    <span className="text-ink-soft block text-xs">Sets up a regular clean (needs a confirmed booking).</span>
                                </span>
                            </label>
                        )}
                        {fieldErrors.repeat && <p className="text-sm text-red-700 sm:col-span-2">{fieldErrors.repeat}</p>}
                        {extras.length > 0 && (
                            <fieldset className="sm:col-span-2">
                                <legend className="text-ink text-sm font-medium">Extras</legend>
                                <div className="mt-2 grid gap-2 sm:grid-cols-2">
                                    {extras.map((extra) => (
                                        <label
                                            key={extra.id}
                                            className="border-line flex cursor-pointer items-center gap-2.5 rounded-xl border p-2.5 text-sm"
                                        >
                                            <Checkbox checked={data.extras.includes(extra.id)} onCheckedChange={() => toggleExtra(extra.id)} />
                                            <span className="text-ink flex-1">{extra.name}</span>
                                            {extra.duration_minutes > 0 && (
                                                <span className="text-ink-soft text-xs">+{extra.duration_minutes} min</span>
                                            )}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        )}
                    </FormSection>

                    <FormSection title="When" description="An arrival window picks whoever is free; an exact time lets you choose who goes.">
                        <div className="sm:col-span-2">
                            <SchedulePicker
                                job={{
                                    serviceId: data.service_id,
                                    bedrooms: data.bedrooms,
                                    bathrooms: data.bathrooms,
                                    frequency: data.frequency,
                                    minutes: data.minutes ?? undefined,
                                    extras: data.extras,
                                }}
                                value={{
                                    date: data.date,
                                    mode: data.mode,
                                    window_key: data.window_key,
                                    start_time: data.start_time,
                                    crew_id: data.crew_id,
                                }}
                                onChange={(value) => setData((current) => ({ ...current, ...value }))}
                                windows={windows}
                                crews={crews}
                                errors={fieldErrors}
                                onAvailability={setAvailability}
                            />
                            {availability && (
                                <p className="text-ink-soft mt-3 text-sm">
                                    Planned for <strong className="text-ink">{formatMinutes(availability.minutes)}</strong>
                                    {availability.price !== null && (
                                        <>
                                            {' '}
                                            · price <strong className="text-ink">{formatMoney(availability.price)}</strong>
                                            {availability.fee > 0 && `, including the ${formatMoney(availability.fee)} booking fee`}
                                        </>
                                    )}
                                    .
                                </p>
                            )}
                        </div>
                    </FormSection>

                    <FormSection title="Details" description="Confirmed straight away, or pending until you hear back.">
                        <fieldset className="sm:col-span-2">
                            <legend className="sr-only">Status</legend>
                            <div className="grid grid-cols-2 gap-2 sm:max-w-sm">
                                {(
                                    [
                                        ['confirmed', 'Confirmed'],
                                        ['pending', 'Pending'],
                                    ] as const
                                ).map(([value, label]) => (
                                    <button
                                        key={value}
                                        type="button"
                                        aria-pressed={data.status === value}
                                        onClick={() => setData('status', value)}
                                        className={cn(
                                            'h-10 cursor-pointer rounded-full border text-sm font-semibold transition-colors',
                                            data.status === value
                                                ? 'bg-teal-deep border-teal-deep text-white'
                                                : 'border-line text-ink hover:border-teal/60',
                                        )}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                        </fieldset>
                        <Field
                            id="booking-price"
                            label="Price"
                            error={errors.price}
                            hint="Empty uses the price for the hours. Includes the booking fee."
                        >
                            <div className="relative">
                                <span
                                    aria-hidden="true"
                                    className="text-ink-soft pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm"
                                >
                                    $
                                </span>
                                <Input
                                    id="booking-price"
                                    inputMode="decimal"
                                    value={data.price}
                                    placeholder={availability?.price ? String(availability.price / 100) : ''}
                                    onChange={(event) => /^\d*\.?\d{0,2}$/.test(event.target.value) && setData('price', event.target.value)}
                                    className="pl-7"
                                />
                            </div>
                        </Field>
                        <Field id="booking-notes" label="Notes from the customer" error={errors.customer_notes} wide>
                            <Textarea
                                id="booking-notes"
                                rows={3}
                                value={data.customer_notes}
                                onChange={(event) => setData('customer_notes', event.target.value)}
                            />
                        </Field>
                        <Field
                            id="booking-crew-note"
                            label="Note for the cleaner"
                            error={fieldErrors.crew_note}
                            hint="Shows on their “My jobs”. They can reply there."
                            wide
                        >
                            <Textarea
                                id="booking-crew-note"
                                rows={3}
                                value={data.crew_note}
                                onChange={(event) => setData('crew_note', event.target.value)}
                            />
                        </Field>
                        <label className="flex items-center gap-2.5 text-sm sm:col-span-2">
                            <Checkbox checked={data.notify} onCheckedChange={(value) => setData('notify', value === true)} />
                            <span className="text-ink">Email the customer the booking details</span>
                        </label>
                    </FormSection>
                </div>

                <div className="mt-6 space-y-4">
                    <ConflictNotice conflicts={fieldErrors.conflicts} onOverride={() => send(true)} processing={processing} />
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing} className="h-11 rounded-full px-8">
                            {processing && <LoaderCircle className="animate-spin" />}
                            Add booking
                        </Button>
                    </div>
                </div>
            </form>
        </AppLayout>
    );
}
