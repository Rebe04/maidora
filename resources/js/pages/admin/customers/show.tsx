import { crewColor, formatDayOf } from '@/components/admin/bookings/shared';
import { Field } from '@/components/admin/form-section';
import { formatMoney } from '@/components/admin/inbox/format';
import { BackLink, ContactActions, NotesPanel, Panel } from '@/components/admin/inbox/record';
import { StatusBadge } from '@/components/admin/inbox/status';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { type Note } from '@/types/inbox';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { KeyRound, LoaderCircle, Pencil, Plus } from 'lucide-react';
import { type FormEventHandler, useEffect, useState } from 'react';

interface Address {
    id: number;
    line1: string;
    line2: string | null;
    suburb: string;
    postcode: string | null;
    accessInstructions: string | null;
    parking: string | null;
    pets: string | null;
    oneLine: string;
}

interface CustomerDetail {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    createdAt: string;
    /** Cents. */
    lifetimeValue: number;
    addresses: Address[];
    bookingsCount: number;
    bookings: {
        id: number;
        reference: string;
        startsAt: string;
        windowLabel: string;
        service: string;
        status: string;
        statusLabel: string;
        crew: { name: string; color: string } | null;
        price: number | null;
    }[];
    series: { id: number; service: string; frequency: string; status: string }[];
}

function AddressDialog({ customerId, address, onClose }: { customerId: number; address: Address | null; onClose: () => void }) {
    const blank = (row: Address | null) => ({
        line1: row?.line1 ?? '',
        line2: row?.line2 ?? '',
        suburb: row?.suburb ?? '',
        postcode: row?.postcode ?? '',
        access_instructions: row?.accessInstructions ?? '',
        parking: row?.parking ?? '',
        pets: row?.pets ?? '',
    });
    const { data, setData, put, processing, errors, clearErrors } = useForm(blank(address));

    useEffect(() => {
        clearErrors();
        setData(blank(address));
        // Only when a (possibly different) address is opened.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [address?.id]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        if (address)
            put(route('admin.customers.addresses.update', { customer: customerId, address: address.id }), {
                preserveScroll: true,
                onSuccess: onClose,
            });
    };

    return (
        <Dialog open={address !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle className="font-display text-2xl">Edit address</DialogTitle>
                    <DialogDescription>Access details are only shown to the team, on bookings and run sheets.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <Field id="address-line1" label="Street address" error={errors.line1}>
                        <Input id="address-line1" value={data.line1} onChange={(event) => setData('line1', event.target.value)} required />
                    </Field>
                    <Field id="address-line2" label="Unit, building (optional)" error={errors.line2}>
                        <Input id="address-line2" value={data.line2} onChange={(event) => setData('line2', event.target.value)} />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field id="address-suburb" label="Suburb" error={errors.suburb}>
                            <Input id="address-suburb" value={data.suburb} onChange={(event) => setData('suburb', event.target.value)} required />
                        </Field>
                        <Field id="address-postcode" label="Postcode" error={errors.postcode}>
                            <Input
                                id="address-postcode"
                                inputMode="numeric"
                                value={data.postcode}
                                onChange={(event) => setData('postcode', event.target.value)}
                            />
                        </Field>
                    </div>
                    <Field id="address-access" label="Getting in" error={errors.access_instructions} hint="Key safe code, alarm, gate…">
                        <Textarea
                            id="address-access"
                            rows={3}
                            value={data.access_instructions}
                            onChange={(event) => setData('access_instructions', event.target.value)}
                        />
                    </Field>
                    <Field id="address-parking" label="Parking" error={errors.parking}>
                        <Input id="address-parking" value={data.parking} onChange={(event) => setData('parking', event.target.value)} />
                    </Field>
                    <Field id="address-pets" label="Pets" error={errors.pets}>
                        <Input id="address-pets" value={data.pets} onChange={(event) => setData('pets', event.target.value)} />
                    </Field>
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing} className="rounded-full px-6">
                            {processing && <LoaderCircle className="animate-spin" />}
                            Save address
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function CustomerShow({ customer, notes }: { customer: CustomerDetail; notes: Note[] }) {
    const { auth } = usePage<SharedData>().props;
    const [editingAddress, setEditingAddress] = useState<Address | null>(null);
    const details = useForm({ name: customer.name, email: customer.email, phone: customer.phone ?? '' });
    // After "Remove personal details" (or an edit elsewhere) the form shows what's saved, never the old details.
    useEffect(() => {
        const saved = { name: customer.name, email: customer.email, phone: customer.phone ?? '' };
        details.setDefaults(saved);
        details.setData(saved);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [customer.name, customer.email, customer.phone]);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Customers', href: route('admin.customers.index') },
        { title: customer.name, href: route('admin.customers.show', customer.id) },
    ];

    const saveDetails: FormEventHandler = (event) => {
        event.preventDefault();
        details.put(route('admin.customers.update', customer.id), { preserveScroll: true, onSuccess: () => details.setDefaults() });
    };

    const anonymize = () => {
        if (
            !window.confirm(
                `Remove ${customer.name}’s personal details? Their bookings are kept, without names, contact details or addresses. This can’t be undone.`,
            )
        )
            return;
        router.post(route('admin.customers.anonymize', customer.id), {}, { preserveScroll: true });
    };

    const destroy = () => {
        if (!window.confirm(`Delete ${customer.name} with all their bookings and notes? This can’t be undone.`)) return;
        router.delete(route('admin.customers.destroy', customer.id));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${customer.name} · Customer`} />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <BackLink href={route('admin.customers.index')} label="Customers" />

                <header className="mt-4 flex flex-wrap items-end justify-between gap-4">
                    <div className="min-w-0">
                        <p className="text-teal-deep text-xs font-semibold tracking-[0.18em] uppercase">Customer</p>
                        <h1 className="font-display text-ink mt-2 text-3xl break-words sm:text-4xl">{customer.name}</h1>
                        <p className="text-ink-soft mt-1 text-sm">
                            {customer.bookingsCount} {customer.bookingsCount === 1 ? 'booking' : 'bookings'} · {formatMoney(customer.lifetimeValue)}{' '}
                            in completed cleans
                        </p>
                    </div>
                    <Button asChild className="h-11 rounded-full px-6">
                        <Link href={route('admin.bookings.create', { customer: customer.id })}>
                            <Plus />
                            Add booking
                        </Link>
                    </Button>
                </header>

                <div className="mt-6 flex flex-col gap-6">
                    <ContactActions name={customer.name} email={customer.email} phone={customer.phone} subject="Your Maidora booking" />

                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <Panel title="Details">
                            <form onSubmit={saveDetails} className="space-y-4">
                                <Field id="customer-name" label="Name" error={details.errors.name}>
                                    <Input
                                        id="customer-name"
                                        value={details.data.name}
                                        onChange={(event) => details.setData('name', event.target.value)}
                                        required
                                    />
                                </Field>
                                <Field id="customer-email" label="Email" error={details.errors.email}>
                                    <Input
                                        id="customer-email"
                                        type="email"
                                        value={details.data.email}
                                        onChange={(event) => details.setData('email', event.target.value)}
                                        required
                                    />
                                </Field>
                                <Field id="customer-phone" label="Phone" error={details.errors.phone}>
                                    <Input
                                        id="customer-phone"
                                        type="tel"
                                        value={details.data.phone}
                                        onChange={(event) => details.setData('phone', event.target.value)}
                                    />
                                </Field>
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={details.processing || !details.isDirty}
                                    className="rounded-full px-5"
                                >
                                    Save details
                                </Button>
                            </form>
                        </Panel>

                        <Panel title="Addresses">
                            {customer.addresses.length === 0 ? (
                                <p className="text-ink-soft text-sm">No addresses yet.</p>
                            ) : (
                                <ul className="divide-line divide-y">
                                    {customer.addresses.map((address) => (
                                        <li key={address.id} className="flex items-start gap-3 py-3 first:pt-0 last:pb-0">
                                            <div className="min-w-0 flex-1 text-sm">
                                                <p className="text-ink break-words">{address.oneLine}</p>
                                                {address.accessInstructions && (
                                                    <p className="text-ink-soft mt-1 flex items-start gap-1.5 break-words">
                                                        <KeyRound aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
                                                        {address.accessInstructions}
                                                    </p>
                                                )}
                                                {(address.parking || address.pets) && (
                                                    <p className="text-ink-soft mt-1 break-words">
                                                        {[address.parking && `Parking: ${address.parking}`, address.pets && `Pets: ${address.pets}`]
                                                            .filter(Boolean)
                                                            .join(' · ')}
                                                    </p>
                                                )}
                                            </div>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => setEditingAddress(address)}
                                                aria-label={`Edit ${address.oneLine}`}
                                            >
                                                <Pencil />
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>
                    </div>

                    {customer.series.length > 0 && (
                        <Panel title="Regular cleans">
                            <ul className="divide-line divide-y text-sm">
                                {customer.series.map((series) => (
                                    <li key={series.id} className="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                                        <span className="text-ink">
                                            {series.service} · {series.frequency}
                                        </span>
                                        <span className="text-ink-soft">{series.status}</span>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}

                    <Panel title="Bookings">
                        {customer.bookings.length === 0 ? (
                            <p className="text-ink-soft text-sm">No bookings yet.</p>
                        ) : (
                            <ul className="divide-line divide-y">
                                {customer.bookings.map((booking) => (
                                    <li key={booking.id} className="relative flex flex-wrap items-center gap-x-4 gap-y-1 py-3 first:pt-0 last:pb-0">
                                        <div className="min-w-0 flex-1">
                                            <Link
                                                href={route('admin.bookings.show', booking.id)}
                                                className="text-ink hover:text-teal-deep font-semibold after:absolute after:inset-0"
                                            >
                                                {formatDayOf(booking.startsAt)} · {booking.windowLabel}
                                            </Link>
                                            <p className="text-ink-soft flex flex-wrap items-center gap-1.5 text-sm">
                                                {booking.service}
                                                {booking.crew && (
                                                    <>
                                                        <span aria-hidden="true">·</span>
                                                        <span
                                                            aria-hidden="true"
                                                            className={cn('size-2 rounded-full', crewColor(booking.crew.color).dot)}
                                                        />
                                                        {booking.crew.name}
                                                    </>
                                                )}
                                            </p>
                                        </div>
                                        {booking.price !== null && (
                                            <span className="text-ink text-sm tabular-nums">{formatMoney(booking.price)}</span>
                                        )}
                                        <StatusBadge status={booking.status} label={booking.statusLabel} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    <NotesPanel notes={notes} inbox="customers" id={customer.id} />

                    {auth.can.deleteContent && (
                        <div className="border-line flex flex-wrap gap-2 border-t pt-6">
                            <Button type="button" variant="outline" onClick={anonymize} className="rounded-full">
                                Remove personal details
                            </Button>
                            <Button type="button" variant="ghost" onClick={destroy} className="rounded-full text-red-700 hover:text-red-800">
                                Delete customer and bookings
                            </Button>
                        </div>
                    )}
                </div>
            </div>

            <AddressDialog customerId={customer.id} address={editingAddress} onClose={() => setEditingAddress(null)} />
        </AppLayout>
    );
}
