import { ConflictNotice } from '@/components/admin/bookings/conflicts';
import { SchedulePicker } from '@/components/admin/bookings/schedule-picker';
import { clockOf, crewColor, dateOf, formatDayOf, formatMinutes, formatTimeOf } from '@/components/admin/bookings/shared';
import { Field } from '@/components/admin/form-section';
import { formatDateTime, formatMoney } from '@/components/admin/inbox/format';
import { BackLink, ContactActions, DeleteRecord, DetailList, NotesPanel, Panel } from '@/components/admin/inbox/record';
import { StatusBadge } from '@/components/admin/inbox/status';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type BookingDetail, type BookingWindow, type CrewRef } from '@/types/bookings';
import { type Note, type Option } from '@/types/inbox';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { CalendarPlus, Clock, ExternalLink, KeyRound, LoaderCircle, MoveRight, Repeat, TriangleAlert } from 'lucide-react';
import { type FormEventHandler, useEffect, useState } from 'react';

interface BookingShowProps {
    booking: BookingDetail;
    notes: Note[];
    /** The statuses it can move to. */
    next: Option[];
    crews: (CrewRef & { is_active: boolean })[];
    windows: BookingWindow[];
}

const SELECT = 'border-input bg-paper text-ink h-10 w-full rounded-md border px-3 text-sm';

const dollars = (cents: number | null) => (cents === null ? '' : String(cents / 100));

function NotifyBox({
    checked,
    onChange,
    label = 'Email the customer about it',
}: {
    checked: boolean;
    onChange: (checked: boolean) => void;
    label?: string;
}) {
    return (
        <label className="flex items-center gap-2.5 text-sm">
            <Checkbox checked={checked} onCheckedChange={(value) => onChange(value === true)} />
            <span className="text-ink">{label}</span>
        </label>
    );
}

/** Decline or cancel: with a reason, and whether the customer is emailed. Mounted fresh each time, so nothing typed carries over. */
function ReasonDialog({ booking, status, onClose }: { booking: BookingDetail; status: 'declined' | 'cancelled'; onClose: () => void }) {
    const { data, setData, patch, processing } = useForm({ status, reason: '', notify: true as boolean });
    const declining = status === 'declined';

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        patch(route('admin.bookings.status', booking.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">{declining ? 'Decline this request' : 'Cancel this booking'}</DialogTitle>
                    <DialogDescription>Its time is freed for other bookings.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <Field
                        id="status-reason"
                        label="Reason (optional)"
                        hint={declining ? 'Included in the email, so word it kindly.' : 'Kept in the booking’s history.'}
                    >
                        <Textarea
                            id="status-reason"
                            rows={3}
                            maxLength={300}
                            value={data.reason}
                            onChange={(event) => setData('reason', event.target.value)}
                        />
                    </Field>
                    <NotifyBox checked={data.notify} onChange={(notify) => setData('notify', notify)} />
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="ghost" onClick={onClose} className="rounded-full">
                            Back
                        </Button>
                        <Button type="submit" disabled={processing} className="rounded-full bg-red-700 px-6 hover:bg-red-800">
                            {processing && <LoaderCircle className="animate-spin" />}
                            {declining ? 'Decline' : 'Cancel booking'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Mark completed, with the final price (mounted when opened, so it starts from the price saved now). */
function CompleteDialog({ booking, onClose }: { booking: BookingDetail; onClose: () => void }) {
    const { data, setData, patch, processing, errors } = useForm({
        status: 'completed',
        price_final: dollars(booking.priceFinal ?? booking.priceEstimate),
        notify: true as boolean,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        patch(route('admin.bookings.status', booking.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">Mark as completed</DialogTitle>
                    <DialogDescription>The final price is kept with the booking.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <Field id="final-price" label="Final price" error={errors.price_final}>
                        <div className="relative">
                            <span aria-hidden="true" className="text-ink-soft pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm">
                                $
                            </span>
                            <Input
                                id="final-price"
                                inputMode="decimal"
                                value={data.price_final}
                                onChange={(event) => /^\d*\.?\d{0,2}$/.test(event.target.value) && setData('price_final', event.target.value)}
                                className="pl-7"
                            />
                        </div>
                    </Field>
                    <NotifyBox
                        checked={data.notify}
                        onChange={(notify) => setData('notify', notify)}
                        label="Send the thank-you email (one-off cleans and a regular clean’s first visit)"
                    />
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing} className="rounded-full px-6">
                            {processing && <LoaderCircle className="animate-spin" />}
                            Mark completed
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Move to another day: an arrival window (a free team is found) or an exact time and team. */
function MoveDialog({
    booking,
    crews,
    windows,
    onClose,
}: {
    booking: BookingDetail;
    crews: CrewRef[];
    windows: BookingWindow[];
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors, transform, clearErrors } = useForm({
        date: dateOf(booking.startsAt),
        mode: 'exact' as 'window' | 'exact',
        window_key: windows.find((window) => window.label === booking.windowLabel)?.key ?? windows[0]?.key ?? '',
        start_time: clockOf(booking.startsAt),
        crew_id: booking.crew ? String(booking.crew.id) : '',
        override: false as boolean,
        notify: true as boolean,
    });
    const fieldErrors = errors as Partial<Record<string, string>>;
    // A clash found for the time sent: once the time changes, "Move anyway" would skip checks nobody saw.
    useEffect(() => clearErrors('conflicts' as keyof typeof data), [data.date, data.mode, data.window_key, data.start_time, data.crew_id]); // eslint-disable-line react-hooks/exhaustive-deps

    const send = (override: boolean) => {
        transform((form) => ({ ...form, override, crew_id: form.crew_id === '' ? null : Number(form.crew_id) }));
        post(route('admin.bookings.move', booking.id), { preserveScroll: true, onSuccess: onClose });
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        send(false);
    };

    return (
        <Dialog open onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">Move booking</DialogTitle>
                    <DialogDescription>
                        Now {formatDayOf(booking.startsAt)}, {formatTimeOf(booking.startsAt)} ({formatMinutes(booking.durationMinutes)}).
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-5">
                    <SchedulePicker
                        job={{
                            serviceId: booking.serviceId,
                            bedrooms: booking.bedrooms,
                            bathrooms: booking.bathrooms,
                            frequency: booking.frequency,
                            extras: booking.extras.map((extra) => extra.id),
                            length: booking.durationMinutes,
                            ignore: booking.id,
                        }}
                        value={data}
                        onChange={(value) => setData((current) => ({ ...current, ...value }))}
                        windows={windows}
                        crews={crews}
                        errors={fieldErrors}
                    />
                    <NotifyBox checked={data.notify} onChange={(notify) => setData('notify', notify)} label="Email the customer the new time" />
                    <ConflictNotice conflicts={fieldErrors.conflicts} onOverride={() => send(true)} action="Move anyway" processing={processing} />
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing} className="rounded-full px-6">
                            {processing && <LoaderCircle className="animate-spin" />}
                            Move booking
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Another day of the week for a weekly clean the customer wants more than once a week: the same
 * clean as a booking of its own, pending, without the booking fee. Confirming it plans its weekly visits.
 */
function AddDayDialog({
    booking,
    crews,
    windows,
    onClose,
}: {
    booking: BookingDetail;
    crews: CrewRef[];
    windows: BookingWindow[];
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors, transform, clearErrors } = useForm({
        date: '',
        mode: 'exact' as 'window' | 'exact',
        window_key: windows.find((window) => window.label === booking.windowLabel)?.key ?? windows[0]?.key ?? '',
        start_time: clockOf(booking.startsAt),
        crew_id: booking.crew ? String(booking.crew.id) : '',
        override: false as boolean,
    });
    const fieldErrors = errors as Partial<Record<string, string>>;
    // As in MoveDialog: a clash shown for one time mustn't be overridden for another.
    useEffect(() => clearErrors('conflicts' as keyof typeof data), [data.date, data.mode, data.window_key, data.start_time, data.crew_id]); // eslint-disable-line react-hooks/exhaustive-deps

    const send = (override: boolean) => {
        transform((form) => ({ ...form, override, crew_id: form.crew_id === '' ? null : Number(form.crew_id) }));
        post(route('admin.bookings.another-day', booking.id), { preserveScroll: true, onSuccess: onClose });
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        send(false);
    };

    return (
        <Dialog open onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">Add another weekly day</DialogTitle>
                    <DialogDescription>
                        The same clean on another day of the week, as a booking of its own ({formatMinutes(booking.durationMinutes)}, no booking fee).
                        It starts as pending: confirm it to email the customer and plan its weekly visits.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-5">
                    <SchedulePicker
                        job={{
                            serviceId: booking.serviceId,
                            bedrooms: booking.bedrooms,
                            bathrooms: booking.bathrooms,
                            frequency: booking.frequency,
                            extras: booking.extras.map((extra) => extra.id),
                            length: booking.durationMinutes,
                        }}
                        value={data}
                        onChange={(value) => setData((current) => ({ ...current, ...value }))}
                        windows={windows}
                        crews={crews}
                        errors={fieldErrors}
                    />
                    <ConflictNotice conflicts={fieldErrors.conflicts} onOverride={() => send(true)} action="Add anyway" processing={processing} />
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing || !data.date} className="rounded-full px-6">
                            {processing && <LoaderCircle className="animate-spin" />}
                            Add this day
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** The hours booked: the price and the planned length follow (mounted when opened, so it starts from the booking as saved). */
function HoursDialog({ booking, onClose }: { booking: BookingDetail; onClose: () => void }) {
    const booked = booking.durationMinutes - booking.extras.reduce((sum, extra) => sum + extra.minutes, 0);
    const { data, setData, patch, processing, errors, transform, clearErrors } = useForm({
        minutes: String(booking.hourOptions.includes(booked) ? booked : (booking.hourOptions[0] ?? '')),
        override: false as boolean,
    });
    const fieldErrors = errors as Partial<Record<string, string>>;
    // A clash found for the hours sent: once they change, "Change anyway" would skip checks nobody saw.
    useEffect(() => clearErrors('conflicts' as keyof typeof data), [data.minutes]); // eslint-disable-line react-hooks/exhaustive-deps

    const send = (override: boolean) => {
        transform((form) => ({ minutes: Number(form.minutes), override }));
        patch(route('admin.bookings.update', booking.id), { preserveScroll: true, onSuccess: onClose });
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        send(false);
    };

    return (
        <Dialog open onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">Change hours</DialogTitle>
                    <DialogDescription>
                        The price follows the service’s hourly rate and the planned end moves. The customer isn’t emailed.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <Field id="booking-hours" label="Hours booked" error={fieldErrors.minutes} hint="Per cleaner. Extras add their own time.">
                        <select
                            id="booking-hours"
                            value={data.minutes}
                            onChange={(event) => setData('minutes', event.target.value)}
                            className={SELECT}
                        >
                            {booking.hourOptions.map((minutes) => (
                                <option key={minutes} value={minutes}>
                                    {formatMinutes(minutes)}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <ConflictNotice conflicts={fieldErrors.conflicts} onOverride={() => send(true)} action="Change anyway" processing={processing} />
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing} className="rounded-full px-6">
                            {processing && <LoaderCircle className="animate-spin" />}
                            Save hours
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** "This and future visits" of a regular clean. */
function SeriesDialog({ booking, crews, onClose }: { booking: BookingDetail; crews: CrewRef[]; onClose: () => void }) {
    const { data, setData, patch, processing, errors } = useForm({
        from: booking.id,
        crew_id: booking.crew ? String(booking.crew.id) : '',
        start_time: clockOf(booking.startsAt),
        // Later visits don't pay the booking fee.
        price: booking.priceEstimate === null ? '' : dollars(booking.priceEstimate - booking.bookingFee),
        duration_minutes: String(booking.durationMinutes),
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        if (!booking.series) return;
        patch(route('admin.series.update', booking.series.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">Change this and future visits</DialogTitle>
                    <DialogDescription>Visits changed on their own keep their changes. Clashes are flagged for you.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field id="series-crew" label="Assigned to" error={errors.crew_id}>
                            <select
                                id="series-crew"
                                value={data.crew_id}
                                onChange={(event) => setData('crew_id', event.target.value)}
                                className={SELECT}
                            >
                                <option value="">Not assigned yet</option>
                                {crews.map((crew) => (
                                    <option key={crew.id} value={crew.id}>
                                        {crew.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field id="series-time" label="Usual start" error={errors.start_time}>
                            <Input
                                id="series-time"
                                type="time"
                                step={900}
                                value={data.start_time}
                                onChange={(event) => setData('start_time', event.target.value)}
                                required
                            />
                        </Field>
                        <Field id="series-price" label="Price per visit" error={errors.price}>
                            <div className="relative">
                                <span
                                    aria-hidden="true"
                                    className="text-ink-soft pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm"
                                >
                                    $
                                </span>
                                <Input
                                    id="series-price"
                                    inputMode="decimal"
                                    value={data.price}
                                    onChange={(event) => /^\d*\.?\d{0,2}$/.test(event.target.value) && setData('price', event.target.value)}
                                    className="pl-7"
                                />
                            </div>
                        </Field>
                        <Field id="series-duration" label="Length" error={errors.duration_minutes} hint="Minutes, in steps of 15.">
                            <Input
                                id="series-duration"
                                inputMode="numeric"
                                value={data.duration_minutes}
                                onChange={(event) => setData('duration_minutes', event.target.value.replace(/\D/g, '').slice(0, 3))}
                                required
                            />
                        </Field>
                    </div>
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing} className="rounded-full px-6">
                            {processing && <LoaderCircle className="animate-spin" />}
                            Save from this visit on
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

const STATUS_ACTIONS: Record<string, string> = {
    confirmed: 'Confirm',
    declined: 'Decline',
    cancelled: 'Cancel booking',
    completed: 'Mark completed',
    no_show: 'No-show',
};

export default function BookingShow({ booking, notes, next, crews, windows }: BookingShowProps) {
    const [reason, setReason] = useState<'declined' | 'cancelled' | null>(null);
    const [completing, setCompleting] = useState(false);
    const [moving, setMoving] = useState(false);
    const [changingHours, setChangingHours] = useState(false);
    const [changingSeries, setChangingSeries] = useState(false);
    const [addingDay, setAddingDay] = useState(false);
    const [frequency, setFrequency] = useState('weekly');
    const price = useForm({ price_final: dollars(booking.priceFinal) });
    // Completing (or another tab) can set the final price: show what's saved.
    useEffect(() => {
        price.setDefaults({ price_final: dollars(booking.priceFinal) });
        price.setData({ price_final: dollars(booking.priceFinal) });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [booking.priceFinal]);
    const activeCrews = crews.filter((crew) => crew.is_active || crew.id === booking.crew?.id);
    const holds = booking.status === 'pending' || booking.status === 'confirmed';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Bookings', href: route('admin.bookings.index') },
        { title: booking.reference, href: route('admin.bookings.show', booking.id) },
    ];

    const changeStatus = (status: string) => {
        if (status === 'declined' || status === 'cancelled') return setReason(status);
        if (status === 'completed') return setCompleting(true);
        if (status === 'no_show' && !window.confirm('Mark this booking as a no-show?')) return;
        router.patch(route('admin.bookings.status', booking.id), { status, notify: true }, { preserveScroll: true });
    };

    const seriesAction = (action: 'pause' | 'resume' | 'end') => {
        if (!booking.series) return;
        if (
            action === 'end' &&
            !window.confirm('End this regular clean? Its upcoming visits are cancelled (no email is sent for each). You can restart it later.')
        )
            return;
        if (
            action === 'resume' &&
            booking.series.status === 'Ended' &&
            !window.confirm('Restart this regular clean? Its visits are planned again from today (no email is sent for each).')
        )
            return;
        router.patch(route('admin.series.status', booking.series.id), { action }, { preserveScroll: true });
    };

    const savePrice: FormEventHandler = (event) => {
        event.preventDefault();
        price.patch(route('admin.bookings.update', booking.id), { preserveScroll: true, onSuccess: () => price.setDefaults() });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${booking.reference} · ${booking.customerName}`} />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <BackLink href={route('admin.bookings.index')} label="Bookings" />

                <header className="mt-4 flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <p className="text-teal-deep text-xs font-semibold tracking-[0.18em] uppercase">
                            {booking.reference} · {booking.source}
                        </p>
                        <h1 className="font-display text-ink mt-2 text-3xl break-words sm:text-4xl">{booking.customerName}</h1>
                        <p className="text-ink mt-1">
                            {booking.isRequest
                                ? 'Website request · day and time not agreed yet'
                                : `${formatDayOf(booking.startsAt)} · arriving ${booking.windowLabel}`}
                        </p>
                    </div>
                    <StatusBadge status={booking.status} label={booking.statusLabel} className="px-3 py-1.5 text-sm" />
                </header>

                {booking.needsAttention && (
                    <div role="status" className="mt-5 flex flex-wrap items-start gap-3 rounded-2xl bg-amber-50 p-4 text-sm text-amber-950">
                        <TriangleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                        <p className="min-w-0 flex-1 break-words">{booking.attentionReason ?? 'This booking needs your attention.'}</p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="rounded-full border-amber-300 bg-white"
                            onClick={() =>
                                router.patch(route('admin.bookings.update', booking.id), { dismiss_attention: true }, { preserveScroll: true })
                            }
                        >
                            Mark as sorted
                        </Button>
                    </div>
                )}

                {next.length > 0 && (
                    <div className="mt-5 flex flex-wrap gap-2">
                        {next.map((option) => (
                            <Button
                                key={option.value}
                                type="button"
                                variant={option.value === 'confirmed' || option.value === 'completed' ? 'default' : 'outline'}
                                onClick={() => changeStatus(option.value)}
                                className={cn(
                                    'h-10 rounded-full px-5',
                                    (option.value === 'declined' || option.value === 'cancelled') && 'text-red-700 hover:text-red-800',
                                )}
                            >
                                {STATUS_ACTIONS[option.value] ?? option.label}
                            </Button>
                        ))}
                    </div>
                )}

                <div className="mt-6 flex flex-col gap-6">
                    {booking.preferences && (
                        <Panel
                            title="Customer’s preferences"
                            actions={
                                booking.canAddDay && (
                                    <Button type="button" variant="outline" size="sm" onClick={() => setAddingDay(true)} className="rounded-full">
                                        <CalendarPlus />
                                        Add another weekly day
                                    </Button>
                                )
                            }
                        >
                            <DetailList items={booking.preferences.map(({ label, value }) => [label, value])} />
                            {booking.visitsPerWeek > 1 && (
                                <div className="bg-linen text-ink mt-4 rounded-2xl p-4 text-sm">
                                    <p className="font-semibold">Wants {booking.visitsPerWeek} cleans a week.</p>
                                    <p className="text-ink-soft mt-1">
                                        This booking is one of them. Add each other day as its own booking: confirming each one plans its weekly
                                        visits.
                                    </p>
                                    {booking.addedDays.length > 0 && (
                                        <p className="mt-2">
                                            Added:{' '}
                                            {booking.addedDays.map((day, index) => (
                                                <span key={day.id}>
                                                    {index > 0 && ', '}
                                                    <Link
                                                        href={route('admin.bookings.show', day.id)}
                                                        className="text-teal-deep font-semibold hover:underline"
                                                    >
                                                        {day.reference}
                                                    </Link>
                                                </span>
                                            ))}{' '}
                                            ({booking.addedDays.length + 1} of {booking.visitsPerWeek})
                                        </p>
                                    )}
                                </div>
                            )}
                        </Panel>
                    )}

                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <Panel
                            title="When"
                            actions={
                                holds && (
                                    <Button type="button" variant="outline" size="sm" onClick={() => setMoving(true)} className="rounded-full">
                                        <MoveRight />
                                        Move
                                    </Button>
                                )
                            }
                        >
                            <DetailList
                                items={[
                                    [
                                        'Day',
                                        booking.isRequest
                                            ? `Not agreed yet (waiting on ${formatDayOf(booking.startsAt)})`
                                            : formatDayOf(booking.startsAt),
                                    ],
                                    ['Arrival window', booking.windowLabel],
                                    [
                                        'Planned',
                                        `${formatTimeOf(booking.startsAt)}–${formatTimeOf(booking.endsAt)} (${formatMinutes(booking.durationMinutes)})`,
                                    ],
                                    [
                                        'Assigned to',
                                        booking.crew ? (
                                            <span key="crew" className="inline-flex items-center gap-1.5">
                                                <span aria-hidden="true" className={cn('size-2 rounded-full', crewColor(booking.crew.color).dot)} />
                                                {booking.crew.name}
                                            </span>
                                        ) : (
                                            'Not assigned yet'
                                        ),
                                    ],
                                ]}
                            />
                        </Panel>

                        <Panel title="Where">
                            <p className="text-ink text-sm break-words">{booking.address.oneLine}</p>
                            <a
                                href={booking.address.mapsUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="text-teal-deep mt-1 inline-flex items-center gap-1 text-sm font-semibold hover:underline"
                            >
                                Open in Maps
                                <ExternalLink aria-hidden="true" className="size-3.5" />
                            </a>
                            <DetailList
                                items={[
                                    [
                                        'Getting in',
                                        booking.address.accessInstructions ? (
                                            <span key="access" className="inline-flex items-start gap-1.5 whitespace-pre-line">
                                                <KeyRound aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
                                                {booking.address.accessInstructions}
                                            </span>
                                        ) : null,
                                    ],
                                    ['Parking', booking.address.parking],
                                    ['Pets', booking.address.pets],
                                ]}
                            />
                        </Panel>
                    </div>

                    <ContactActions
                        name={booking.customer.name}
                        email={booking.customer.email}
                        phone={booking.customer.phone}
                        subject={`Your Maidora booking ${booking.reference}`}
                    />

                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <Panel
                            title="The clean"
                            actions={
                                holds &&
                                booking.hourOptions.length > 0 && (
                                    <Button type="button" variant="outline" size="sm" onClick={() => setChangingHours(true)} className="rounded-full">
                                        <Clock />
                                        Hours
                                    </Button>
                                )
                            }
                        >
                            <DetailList
                                items={[
                                    ['Service', booking.service],
                                    ['Home', `${booking.bedrooms} bedrooms · ${booking.bathrooms} bathrooms`],
                                    ['How often', booking.frequencyLabel],
                                    ['Extras', booking.extras.length > 0 ? booking.extras.map((extra) => extra.name).join(', ') : null],
                                    [
                                        'Price',
                                        booking.priceEstimate === null
                                            ? null
                                            : formatMoney(booking.priceEstimate) +
                                              (booking.bookingFee > 0 ? ` (includes ${formatMoney(booking.bookingFee)} booking fee)` : ''),
                                    ],
                                    [
                                        'Customer',
                                        <Link
                                            key="customer"
                                            href={route('admin.customers.show', booking.customer.id)}
                                            className="text-teal-deep font-semibold hover:underline"
                                        >
                                            {booking.customer.name}
                                        </Link>,
                                    ],
                                    [
                                        'Quote request',
                                        booking.quoteId ? (
                                            <Link
                                                key="quote"
                                                href={route('admin.quotes.show', booking.quoteId)}
                                                className="text-teal-deep font-semibold hover:underline"
                                            >
                                                View the request
                                            </Link>
                                        ) : null,
                                    ],
                                ]}
                            />
                            {booking.customerNotes && (
                                <div className="bg-linen mt-4 rounded-2xl p-4">
                                    <p className="text-ink-soft text-xs font-semibold tracking-wide uppercase">From the customer</p>
                                    <p className="text-ink mt-1 text-sm break-words whitespace-pre-line">{booking.customerNotes}</p>
                                </div>
                            )}
                            {booking.cancelReason && (
                                <p className="text-ink-soft mt-4 text-sm break-words">
                                    {booking.status === 'declined' ? 'Declined' : 'Cancelled'}
                                    {booking.cancelledBy === 'customer' ? ' by the customer' : ''}: {booking.cancelReason}
                                </p>
                            )}
                        </Panel>

                        <div className="flex flex-col gap-6">
                            <Panel title="Final price">
                                <form onSubmit={savePrice} className="flex flex-wrap items-end gap-3">
                                    <div className="min-w-0 flex-1">
                                        <Field
                                            id="booking-final-price"
                                            label="Charged"
                                            error={price.errors.price_final}
                                            hint="Empty until the clean is done."
                                        >
                                            <div className="relative">
                                                <span
                                                    aria-hidden="true"
                                                    className="text-ink-soft pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm"
                                                >
                                                    $
                                                </span>
                                                <Input
                                                    id="booking-final-price"
                                                    inputMode="decimal"
                                                    value={price.data.price_final}
                                                    onChange={(event) =>
                                                        /^\d*\.?\d{0,2}$/.test(event.target.value) && price.setData('price_final', event.target.value)
                                                    }
                                                    className="pl-7"
                                                />
                                            </div>
                                        </Field>
                                    </div>
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        disabled={price.processing || !price.isDirty}
                                        className="mb-5 rounded-full"
                                    >
                                        Save
                                    </Button>
                                </form>
                            </Panel>

                            <Panel title="Regular clean">
                                {booking.series ? (
                                    <>
                                        <p className="text-ink flex items-center gap-2 text-sm">
                                            <Repeat aria-hidden="true" className="text-teal-deep size-4" />
                                            {booking.series.frequency} · {booking.series.status}
                                        </p>
                                        <div className="mt-4 flex flex-wrap gap-2">
                                            {booking.series.status !== 'Ended' && holds && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => setChangingSeries(true)}
                                                    className="rounded-full"
                                                >
                                                    Change from this visit
                                                </Button>
                                            )}
                                            {booking.series.status === 'Active' && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => seriesAction('pause')}
                                                    className="rounded-full"
                                                >
                                                    Pause
                                                </Button>
                                            )}
                                            {booking.series.status !== 'Active' && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => seriesAction('resume')}
                                                    className="rounded-full"
                                                >
                                                    {booking.series.status === 'Ended' ? 'Restart regular clean' : 'Resume'}
                                                </Button>
                                            )}
                                            {booking.series.status !== 'Ended' && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => seriesAction('end')}
                                                    className="rounded-full text-red-700 hover:text-red-800"
                                                >
                                                    End regular clean
                                                </Button>
                                            )}
                                        </div>
                                    </>
                                ) : booking.status === 'confirmed' ? (
                                    <div className="flex flex-wrap items-end gap-2">
                                        <label className="text-sm">
                                            <span className="text-ink-soft block text-xs">Repeat this clean</span>
                                            <select
                                                value={frequency}
                                                onChange={(event) => setFrequency(event.target.value)}
                                                className={cn(SELECT, 'w-auto')}
                                            >
                                                <option value="weekly">Weekly</option>
                                                <option value="fortnightly">Fortnightly</option>
                                                <option value="monthly">Every 4 weeks</option>
                                            </select>
                                        </label>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(route('admin.bookings.series.store', booking.id), { frequency }, { preserveScroll: true })
                                            }
                                            className="h-10 rounded-full"
                                        >
                                            Make it regular
                                        </Button>
                                    </div>
                                ) : (
                                    <p className="text-ink-soft text-sm">A confirmed booking can be made a regular clean.</p>
                                )}
                            </Panel>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <Panel title="History">
                            {booking.history.length === 0 ? (
                                <p className="text-ink-soft text-sm">Nothing recorded yet.</p>
                            ) : (
                                <ol className="space-y-3">
                                    {booking.history.map((event) => (
                                        <li key={event.id} className="text-sm">
                                            <p className="text-ink break-words">{event.text}</p>
                                            <p className="text-ink-soft text-xs">{formatDateTime(event.at)}</p>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </Panel>
                        <NotesPanel notes={notes} inbox="bookings" id={booking.id} />
                    </div>

                    <div className="px-1">
                        <DeleteRecord url={route('admin.bookings.destroy', booking.id)} what="booking" />
                    </div>
                </div>
            </div>

            {reason && <ReasonDialog key={reason} booking={booking} status={reason} onClose={() => setReason(null)} />}
            {completing && <CompleteDialog booking={booking} onClose={() => setCompleting(false)} />}
            {changingHours && <HoursDialog booking={booking} onClose={() => setChangingHours(false)} />}
            {moving && <MoveDialog booking={booking} crews={activeCrews} windows={windows} onClose={() => setMoving(false)} />}
            {addingDay && <AddDayDialog booking={booking} crews={activeCrews} windows={windows} onClose={() => setAddingDay(false)} />}
            {changingSeries && <SeriesDialog booking={booking} crews={activeCrews} onClose={() => setChangingSeries(false)} />}
        </AppLayout>
    );
}
