import { crewColor, formatTimeOf } from '@/components/admin/bookings/shared';
import { formatMoney, timeAgo } from '@/components/admin/inbox/format';
import { fadeUp, stagger } from '@/components/site/motion';
import { Sparkle } from '@/components/site/ui';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    BriefcaseBusiness,
    ClipboardList,
    ExternalLink,
    House,
    Inbox,
    Mail,
    SlidersHorizontal,
    Sparkles,
    TriangleAlert,
    UserRound,
} from 'lucide-react';
import { m } from 'motion/react';
import { type ReactNode } from 'react';

interface RecentItem {
    type: 'quote' | 'message' | 'application';
    id: number;
    name: string;
    summary: string;
    isNew: boolean;
    createdAt: string;
    url: string;
}

interface DashboardProps {
    stats: {
        newQuotes: number;
        newMessages: number;
        newApplications: number;
        quotesThisMonth: number;
        /** In cents. */
        wonThisMonth: number;
        wonCountThisMonth: number;
        /** In cents. */
        openValue: number;
    };
    /** Null until the business has teams or bookings. */
    bookings: {
        today: {
            id: number;
            startsAt: string;
            customerName: string;
            suburb: string;
            crew: { name: string; color: string } | null;
            status: string;
            needsAttention: boolean;
        }[];
        pending: number;
        attention: number;
        weekCount: number;
        /** In cents. */
        weekValue: number;
    } | null;
    trend: { date: string; count: number }[];
    pipeline: { status: string; label: string; count: number }[];
    recent: RecentItem[];
}

/** Today's jobs, with links to what needs doing. */
function TodayPanel({ bookings }: { bookings: NonNullable<DashboardProps['bookings']> }) {
    const nudges = [
        {
            count: bookings.pending,
            text: bookings.pending === 1 ? 'booking to confirm' : 'bookings to confirm',
            href: route('admin.bookings.index', { tab: 'pending' }),
        },
        {
            count: bookings.attention,
            text: bookings.attention === 1 ? 'needs your attention' : 'need your attention',
            href: route('admin.bookings.index', { tab: 'attention' }),
        },
    ].filter((nudge) => nudge.count > 0);

    return (
        <m.section variants={fadeUp} className="border-line bg-paper mt-6 rounded-[1.5rem] border p-6">
            <div className="flex flex-wrap items-baseline justify-between gap-3">
                <h2 className="font-display text-ink text-2xl">Today’s cleans</h2>
                <p className="text-ink-soft text-sm">
                    This week: <span className="text-ink font-semibold tabular-nums">{bookings.weekCount}</span>{' '}
                    {bookings.weekCount === 1 ? 'clean' : 'cleans'} ·{' '}
                    <span className="text-ink font-semibold tabular-nums">{formatMoney(bookings.weekValue)}</span>
                </p>
            </div>

            {nudges.length > 0 && (
                <div className="mt-4 flex flex-wrap gap-2">
                    {nudges.map((nudge) => (
                        <Link
                            key={nudge.text}
                            href={nudge.href}
                            className="inline-flex items-center gap-2 rounded-full bg-amber-50 px-3.5 py-1.5 text-sm font-medium text-amber-950 hover:bg-amber-100"
                        >
                            <span className="font-semibold tabular-nums">{nudge.count}</span> {nudge.text}
                            <ArrowUpRight aria-hidden="true" className="size-3.5" />
                        </Link>
                    ))}
                </div>
            )}

            {bookings.today.length === 0 ? (
                <p className="text-ink-soft mt-4 text-sm">No cleans booked for today.</p>
            ) : (
                <ul className="divide-line mt-4 divide-y">
                    {bookings.today.map((job) => (
                        <li key={job.id} className="relative flex items-center gap-3 py-3">
                            <span className="text-ink w-16 shrink-0 text-sm font-semibold tabular-nums">{formatTimeOf(job.startsAt)}</span>
                            <span
                                aria-hidden="true"
                                className={cn('size-2.5 shrink-0 rounded-full', job.crew ? crewColor(job.crew.color).dot : 'bg-ink-soft/30')}
                            />
                            <div className="min-w-0 flex-1">
                                <Link
                                    href={route('admin.bookings.show', job.id)}
                                    className="text-ink hover:text-teal-deep block truncate font-semibold after:absolute after:inset-0"
                                >
                                    {job.customerName}
                                </Link>
                                <p className="text-ink-soft truncate text-sm">
                                    {job.suburb} · {job.crew?.name ?? 'Not assigned yet'}
                                    {job.status === 'pending' ? ' · pending' : job.status === 'completed' ? ' · done' : ''}
                                </p>
                            </div>
                            {job.needsAttention && <TriangleAlert aria-label="Needs attention" className="size-4 shrink-0 text-amber-700" />}
                        </li>
                    ))}
                </ul>
            )}

            <div className="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm font-semibold">
                <Link href={route('admin.bookings.calendar', { view: 'day' })} className="text-teal-deep hover:underline">
                    Open today’s calendar
                </Link>
                <Link href={route('admin.bookings.run-sheet')} className="text-teal-deep hover:underline">
                    Run sheet
                </Link>
            </div>
        </m.section>
    );
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/admin' }];

const TYPE_ICONS = { quote: ClipboardList, message: Mail, application: BriefcaseBusiness } as const;

/** Solid colours for the pipeline bars (the status badges' pastels are too faint as bars). */
const BAR_COLORS: Record<string, string> = {
    new: 'bg-teal-deep',
    contacted: 'bg-sky-500',
    quoted: 'bg-amber-400',
    won: 'bg-teal',
    lost: 'bg-ink-soft/40',
};

const shortDate = new Intl.DateTimeFormat('en-AU', { day: 'numeric', month: 'short', timeZone: 'UTC' });
const day = (date: string) => shortDate.format(new Date(`${date}T00:00:00Z`));

function greeting(date = new Date()) {
    const hour = date.getHours();

    return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
}

function StatCard({
    label,
    value,
    hint,
    href,
    featured = false,
}: {
    label: string;
    value: ReactNode;
    hint: string;
    href?: string;
    featured?: boolean;
}) {
    const body = (
        <>
            {featured && <Sparkle className="absolute -top-6 -right-6 size-28 text-white/10" />}
            <p className={featured ? 'text-mint text-sm' : 'text-ink-soft text-sm'}>{label}</p>
            <p className="font-display mt-3 text-4xl tabular-nums sm:text-5xl">{value}</p>
            <p className={featured ? 'mt-2 text-sm text-white/75' : 'text-ink-soft mt-2 text-sm'}>{hint}</p>
        </>
    );
    const className = cn(
        'relative block overflow-hidden rounded-[1.5rem] p-6 transition-colors',
        featured ? 'bg-teal-deep hover:bg-teal-night text-white' : 'border-line bg-paper text-ink hover:border-teal/60 border',
    );

    return (
        <m.div variants={fadeUp}>
            {href ? (
                <Link href={href} className={className}>
                    {body}
                </Link>
            ) : (
                <div className={className}>{body}</div>
            )}
        </m.div>
    );
}

/** Requests per day as bars; the same numbers are in a table for screen readers. */
function TrendChart({ trend }: { trend: DashboardProps['trend'] }) {
    const max = Math.max(1, ...trend.map((point) => point.count));
    const total = trend.reduce((sum, point) => sum + point.count, 0);
    const width = 300;
    const height = 96;
    const gap = 2;
    const bar = (width - gap * (trend.length - 1)) / trend.length;

    return (
        <div>
            <div className="flex items-baseline justify-between gap-3">
                <h2 className="font-display text-ink text-2xl">Quote requests</h2>
                <p className="text-ink-soft text-sm">
                    <span className="text-ink font-semibold tabular-nums">{total}</span> in the last {trend.length} days
                </p>
            </div>
            <svg viewBox={`0 0 ${width} ${height}`} preserveAspectRatio="none" aria-hidden="true" className="mt-5 h-28 w-full">
                {trend.map((point, index) => {
                    const barHeight = point.count === 0 ? 2 : Math.max(4, (point.count / max) * (height - 4));

                    return (
                        <rect
                            key={point.date}
                            x={index * (bar + gap)}
                            y={height - barHeight}
                            width={bar}
                            height={barHeight}
                            rx={Math.min(2, bar / 2)}
                            className={point.count === 0 ? 'fill-line' : 'fill-teal'}
                        >
                            <title>{`${day(point.date)}: ${point.count}`}</title>
                        </rect>
                    );
                })}
            </svg>
            <div className="text-ink-soft mt-2 flex justify-between text-xs">
                <span>{trend.length > 0 && day(trend[0].date)}</span>
                <span>Today</span>
            </div>
            <table className="sr-only">
                <caption>Quote requests per day, last {trend.length} days</caption>
                <thead>
                    <tr>
                        <th scope="col">Day</th>
                        <th scope="col">Requests</th>
                    </tr>
                </thead>
                <tbody>
                    {trend.map((point) => (
                        <tr key={point.date}>
                            <th scope="row">{day(point.date)}</th>
                            <td>{point.count}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/** Where every request is in the pipeline, as bars against the largest step. */
function Pipeline({ pipeline }: { pipeline: DashboardProps['pipeline'] }) {
    const max = Math.max(1, ...pipeline.map((step) => step.count));

    return (
        <div>
            <h2 className="font-display text-ink text-2xl">Pipeline</h2>
            <ul className="mt-5 space-y-3">
                {pipeline.map((step) => (
                    <li key={step.status}>
                        <Link href={route('admin.quotes.index', { view: 'list', status: step.status })} className="group block">
                            <div className="flex items-center justify-between text-sm">
                                <span className="text-ink group-hover:text-teal-deep font-medium">{step.label}</span>
                                <span className="text-ink-soft tabular-nums">{step.count}</span>
                            </div>
                            <div className="bg-linen mt-1.5 h-2 overflow-hidden rounded-full">
                                <div
                                    className={cn('h-full rounded-full', BAR_COLORS[step.status] ?? 'bg-teal')}
                                    style={{ width: `${(step.count / max) * 100}%` }}
                                />
                            </div>
                        </Link>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function QuickLink({
    href,
    icon,
    title,
    description,
    external = false,
}: {
    href: string;
    icon: ReactNode;
    title: string;
    description: string;
    external?: boolean;
}) {
    const content = (
        <>
            <span className="bg-mint text-teal-deep flex size-10 shrink-0 items-center justify-center rounded-xl">{icon}</span>
            <span className="flex-1">
                <span className="text-ink block font-semibold">{title}</span>
                <span className="text-ink-soft block text-sm">{description}</span>
            </span>
            <ArrowUpRight className="text-ink-soft group-hover:text-teal-deep size-4 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
        </>
    );
    const className = 'group flex items-center gap-4 rounded-2xl border border-line bg-paper p-4 transition-colors hover:border-teal/60';

    return external ? (
        <a href={href} target="_blank" rel="noopener" className={className}>
            {content}
        </a>
    ) : (
        <Link href={href} className={className}>
            {content}
        </Link>
    );
}

export default function Dashboard({ stats, bookings, trend, pipeline, recent }: DashboardProps) {
    const { auth } = usePage<SharedData>().props;
    const firstName = auth.user.name.split(' ')[0];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />

            <m.div initial="hidden" animate="visible" variants={stagger(0.08)} className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-8">
                <m.header variants={fadeUp}>
                    <p className="text-teal-deep text-xs font-semibold tracking-[0.18em] uppercase" suppressHydrationWarning>
                        {new Date().toLocaleDateString('en-AU', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'Australia/Adelaide' })}
                    </p>
                    <h1 className="font-display text-ink mt-2 text-4xl sm:text-5xl" suppressHydrationWarning>
                        {greeting()}, <em className="text-teal-deep">{firstName}</em>
                    </h1>
                </m.header>

                <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard
                        featured
                        label="New quote requests"
                        value={stats.newQuotes}
                        hint={`${stats.quotesThisMonth} this month`}
                        href={route('admin.quotes.index', { view: 'list', status: 'new' })}
                    />
                    <StatCard
                        label="New messages"
                        value={stats.newMessages}
                        hint="From the Contact page"
                        href={route('admin.messages.index', { status: 'new' })}
                    />
                    <StatCard
                        label="New job applications"
                        value={stats.newApplications}
                        hint="From the Join Our Team page"
                        href={route('admin.applications.index', { status: 'new' })}
                    />
                    <StatCard
                        label="Won this month"
                        value={formatMoney(stats.wonThisMonth)}
                        hint={`${stats.wonCountThisMonth} ${stats.wonCountThisMonth === 1 ? 'job' : 'jobs'} · ${formatMoney(stats.openValue)} still open`}
                    />
                </div>

                {bookings && <TodayPanel bookings={bookings} />}

                <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-5">
                    <m.section variants={fadeUp} className="border-line bg-paper rounded-[1.5rem] border p-6 lg:col-span-3">
                        <TrendChart trend={trend} />
                    </m.section>
                    <m.section variants={fadeUp} className="border-line bg-paper rounded-[1.5rem] border p-6 lg:col-span-2">
                        <Pipeline pipeline={pipeline} />
                    </m.section>
                </div>

                <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-5">
                    <m.section variants={fadeUp} className="border-line bg-paper rounded-[1.5rem] border p-6 lg:col-span-3">
                        <h2 className="font-display text-ink text-2xl">Recent activity</h2>

                        {recent.length === 0 ? (
                            <div className="flex flex-col items-center py-12 text-center">
                                <span className="bg-mint text-teal-deep flex size-14 items-center justify-center rounded-full">
                                    <Inbox className="size-6" />
                                </span>
                                <p className="text-ink mt-4 font-semibold">Nothing yet</p>
                                <p className="text-ink-soft mt-1 max-w-xs text-sm">
                                    Quote requests, messages and job applications appear here as soon as they arrive.
                                </p>
                            </div>
                        ) : (
                            <ul className="divide-line mt-4 divide-y">
                                {recent.map((item) => {
                                    const Icon = TYPE_ICONS[item.type];

                                    return (
                                        <li key={`${item.type}-${item.id}`} className="relative flex items-center gap-3 py-3.5">
                                            <span className="bg-linen text-teal-deep flex size-9 shrink-0 items-center justify-center rounded-xl">
                                                <Icon aria-hidden="true" className="size-4" />
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <Link
                                                    href={item.url}
                                                    className="text-ink hover:text-teal-deep block truncate font-semibold after:absolute after:inset-0"
                                                >
                                                    {item.name}
                                                </Link>
                                                <p className="text-ink-soft truncate text-sm">{item.summary}</p>
                                            </div>
                                            <div className="flex shrink-0 flex-col items-end gap-1">
                                                {item.isNew && (
                                                    <span className="bg-teal-deep rounded-full px-2.5 py-0.5 text-xs font-semibold text-white">
                                                        New
                                                    </span>
                                                )}
                                                <span className="text-ink-soft text-xs" suppressHydrationWarning>
                                                    {timeAgo(item.createdAt)}
                                                </span>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </m.section>

                    <m.section variants={fadeUp} className="space-y-3 lg:col-span-2">
                        <h2 className="font-display text-ink px-1 text-2xl">Quick links</h2>
                        <QuickLink
                            href="/admin/pages/home"
                            icon={<House className="size-4" />}
                            title="Edit the home page"
                            description="Texts, sections and live preview"
                        />
                        <QuickLink
                            href="/admin/services"
                            icon={<Sparkles className="size-4" />}
                            title="Services"
                            description="Pages, photos and FAQs"
                        />
                        <QuickLink
                            href="/"
                            external
                            icon={<ExternalLink className="size-4" />}
                            title="View website"
                            description="See what visitors see"
                        />
                        {auth.can.manageSettings && (
                            <QuickLink
                                href="/admin/forms"
                                icon={<SlidersHorizontal className="size-4" />}
                                title="Forms"
                                description="Notifications and confirmations"
                            />
                        )}
                        <QuickLink
                            href="/settings/profile"
                            icon={<UserRound className="size-4" />}
                            title="Your account"
                            description="Name, email and password"
                        />
                    </m.section>
                </div>
            </m.div>
        </AppLayout>
    );
}
