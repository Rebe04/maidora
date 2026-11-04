import { formatDate, formatDateTime } from '@/components/admin/inbox/format';
import { BackLink, ContactActions, DeleteRecord, DetailList, NotesPanel, Panel, Received } from '@/components/admin/inbox/record';
import { StatusSelect } from '@/components/admin/inbox/status';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type Note, type Option, type QuoteDetail, type TeamMember } from '@/types/inbox';
import { Head, Link, useForm } from '@inertiajs/react';
import { CalendarCheck, CalendarPlus, ExternalLink } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface QuoteShowProps {
    quote: QuoteDetail;
    notes: Note[];
    statuses: Option[];
    team: TeamMember[];
}

const FREQUENCIES: Record<string, string> = { weekly: 'Weekly', fortnightly: 'Fortnightly', once: 'One-off' };

/** The estimated value (dollars) and who follows the lead up. */
function LeadForm({ quote, team }: { quote: QuoteDetail; team: TeamMember[] }) {
    const { data, setData, patch, processing, errors, isDirty } = useForm({
        estimated_value: quote.estimatedValue === null ? '' : (quote.estimatedValue / 100).toFixed(quote.estimatedValue % 100 ? 2 : 0),
        assigned_to: quote.assignedTo === null ? '' : String(quote.assignedTo),
    });

    const save: FormEventHandler = (event) => {
        event.preventDefault();
        patch(route('admin.quotes.update', quote.id), { preserveScroll: true });
    };

    return (
        <form onSubmit={save} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-1">
            <div>
                <label htmlFor="estimated_value" className="text-ink text-sm font-semibold">
                    Estimated value
                </label>
                <div className="relative mt-1.5">
                    <span aria-hidden="true" className="text-ink-soft pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm">
                        $
                    </span>
                    <Input
                        id="estimated_value"
                        inputMode="decimal"
                        value={data.estimated_value}
                        onChange={(event) => setData('estimated_value', event.target.value.replace(/[^\d.]/g, ''))}
                        placeholder="0"
                        aria-invalid={errors.estimated_value ? true : undefined}
                        aria-describedby="estimated_value-hint"
                        className="h-11 pl-7"
                    />
                </div>
                <p id="estimated_value-hint" className={errors.estimated_value ? 'mt-1.5 text-sm text-red-700' : 'text-ink-soft mt-1.5 text-xs'}>
                    {errors.estimated_value ?? 'What the job is worth (AUD), for the dashboard’s totals.'}
                </p>
            </div>
            <div>
                <label htmlFor="assigned_to" className="text-ink text-sm font-semibold">
                    Assigned to
                </label>
                <select
                    id="assigned_to"
                    value={data.assigned_to}
                    onChange={(event) => setData('assigned_to', event.target.value)}
                    aria-invalid={errors.assigned_to ? true : undefined}
                    className="border-input bg-paper text-ink mt-1.5 h-11 w-full rounded-md border px-3 text-sm"
                >
                    <option value="">Nobody yet</option>
                    {team.map((member) => (
                        <option key={member.id} value={String(member.id)}>
                            {member.name}
                        </option>
                    ))}
                </select>
                {errors.assigned_to && <p className="mt-1.5 text-sm text-red-700">{errors.assigned_to}</p>}
            </div>
            <div className="sm:col-span-2 lg:col-span-1">
                <Button type="submit" disabled={processing || !isDirty} className="h-11 w-full rounded-full px-6 sm:w-auto">
                    Save
                </Button>
            </div>
        </form>
    );
}

export default function QuoteShow({ quote, notes, statuses, team }: QuoteShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Quote requests', href: route('admin.quotes.index') },
        { title: quote.name, href: route('admin.quotes.show', quote.id) },
    ];
    const utm = quote.utm ? Object.entries(quote.utm).map(([key, value]) => `${key.replace('utm_', '')}: ${value}`) : [];
    const dial = quote.phone?.replace(/[^\d+]/g, '');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${quote.name} · Quote request`} />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <BackLink href={route('admin.quotes.index')} label="Quote requests" />

                <header className="mt-4 flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <p className="text-teal-deep text-xs font-semibold tracking-[0.18em] uppercase">Quote request</p>
                        <h1 className="font-display text-ink mt-2 text-3xl break-words sm:text-4xl">{quote.name}</h1>
                        <p className="text-ink-soft mt-1 text-sm">
                            <Received at={quote.createdAt} />
                        </p>
                    </div>
                    <StatusSelect
                        status={quote.status}
                        statuses={statuses}
                        url={route('admin.quotes.update', quote.id)}
                        label="Status"
                        className="[&_select]:h-11 [&_select]:text-base"
                    />
                </header>

                <div className="mt-6 flex flex-col gap-3">
                    <ContactActions
                        name={quote.name}
                        email={quote.email}
                        phone={quote.phone}
                        subject={`Your Maidora cleaning quote — ${quote.suburb}`}
                    />
                    <div>
                        {quote.bookingId ? (
                            <Button asChild variant="outline" className="h-11 rounded-full px-5">
                                <Link href={route('admin.bookings.show', quote.bookingId)}>
                                    <CalendarCheck />
                                    View the booking
                                </Link>
                            </Button>
                        ) : (
                            <Button asChild variant="outline" className="h-11 rounded-full px-5">
                                <Link href={route('admin.bookings.create', { quote: quote.id })}>
                                    <CalendarPlus />
                                    Book this clean
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-5">
                    <div className="flex flex-col gap-6 lg:col-span-3">
                        <Panel title="What they asked for">
                            <DetailList
                                items={[
                                    ['Service', quote.service],
                                    ['Suburb', quote.suburb],
                                    ['Bedrooms', quote.bedrooms],
                                    ['Bathrooms', quote.bathrooms],
                                    ['How often', quote.frequency ? (FREQUENCIES[quote.frequency] ?? quote.frequency) : null],
                                    ['Preferred date', quote.preferredDate ? formatDate(quote.preferredDate) : null],
                                    ['Priorities', quote.priorities ? <span className="whitespace-pre-line">{quote.priorities}</span> : null],
                                ]}
                            />
                        </Panel>

                        <Panel title="Contact details">
                            <DetailList
                                items={[
                                    [
                                        'Email',
                                        <a key="email" href={`mailto:${encodeURIComponent(quote.email)}`} className="text-teal-deep hover:underline">
                                            {quote.email}
                                        </a>,
                                    ],
                                    [
                                        'Phone',
                                        quote.phone && dial ? (
                                            <a key="phone" href={`tel:${dial}`} className="text-teal-deep hover:underline">
                                                {quote.phone}
                                            </a>
                                        ) : null,
                                    ],
                                ]}
                            />
                        </Panel>

                        <NotesPanel notes={notes} inbox="quotes" id={quote.id} />
                    </div>

                    <div className="flex flex-col gap-6 lg:col-span-2">
                        <Panel title="Follow-up">
                            <LeadForm key={`${quote.estimatedValue}-${quote.assignedTo}`} quote={quote} team={team} />
                        </Panel>

                        <Panel title="Where it came from">
                            <DetailList
                                items={[
                                    [
                                        'Sent from',
                                        quote.sourceUrl ? (
                                            <a
                                                key="source"
                                                href={quote.sourceUrl}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="text-teal-deep inline-flex items-center gap-1 break-all hover:underline"
                                            >
                                                {quote.sourceUrl.replace(/^https?:\/\/[^/]+/i, '') || '/'}
                                                <ExternalLink aria-hidden="true" className="size-3.5 shrink-0" />
                                            </a>
                                        ) : null,
                                    ],
                                    ['Campaign', utm.length > 0 ? utm.join(' · ') : null],
                                    ['Status changed', quote.statusChangedAt ? formatDateTime(quote.statusChangedAt) : null],
                                ]}
                            />
                        </Panel>

                        <div className="px-1">
                            <DeleteRecord url={route('admin.quotes.destroy', quote.id)} what="quote request" />
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
