import { timeAgo } from '@/components/admin/inbox/format';
import { EmptyInbox, ExportLink, NotesCount, Pagination, SearchBox, StatusTabs, useInboxFilters } from '@/components/admin/inbox/inbox-list';
import { StatusBadge } from '@/components/admin/inbox/status';
import { PageHeader } from '@/components/admin/page-header';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type MessageRow, type Option, type Paginated, type StatusCounts } from '@/types/inbox';
import { Head, Link } from '@inertiajs/react';

interface MessagesIndexProps {
    filters: { status: string | null; search: string };
    counts: StatusCounts;
    statuses: Option[];
    messages: Paginated<MessageRow>;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Messages', href: '/admin/messages' }];

export default function MessagesIndex({ filters, counts, statuses, messages }: MessagesIndexProps) {
    const { visit, exportHref } = useInboxFilters('admin.messages.index', filters);
    const labels = Object.fromEntries(statuses.map((status) => [status.value, status.label]));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Messages" />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader eyebrow="Inbox" title="Messages" description="Questions and feedback sent from the Contact page." />

                <div className="mt-8 flex flex-col gap-4">
                    <StatusTabs statuses={statuses} counts={counts} active={filters.status} onChange={(status) => visit({ status })} />
                    <div className="flex flex-wrap items-center gap-2">
                        <SearchBox value={filters.search} onSearch={(search) => visit({ search })} placeholder="Search people or messages" />
                        <div className="sm:ml-auto">
                            <ExportLink href={exportHref('admin.messages.export')} />
                        </div>
                    </div>
                </div>

                {counts.all === 0 ? (
                    <EmptyInbox title="No messages yet">Messages from the Contact page will appear here.</EmptyInbox>
                ) : messages.data.length === 0 ? (
                    <EmptyInbox title="No messages match">Try another status or clear the search.</EmptyInbox>
                ) : (
                    <>
                        <ul className="border-line bg-paper divide-line mt-6 divide-y rounded-[1.5rem] border p-1 sm:p-2">
                            {messages.data.map((message) => (
                                <li
                                    key={message.id}
                                    className="focus-within:ring-teal relative flex items-start gap-3 rounded-xl px-3 py-3.5 focus-within:ring-2 sm:gap-4"
                                >
                                    <span
                                        aria-hidden="true"
                                        className={cn('mt-2 size-2 shrink-0 rounded-full', message.status === 'new' ? 'bg-teal' : 'bg-transparent')}
                                    />
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-baseline justify-between gap-3">
                                            <Link
                                                href={route('admin.messages.show', message.id)}
                                                className={cn(
                                                    'text-ink hover:text-teal-deep truncate after:absolute after:inset-0',
                                                    message.status === 'new' ? 'font-bold' : 'font-semibold',
                                                )}
                                            >
                                                {message.name}
                                            </Link>
                                            <span className="text-ink-soft shrink-0 text-xs" suppressHydrationWarning>
                                                {timeAgo(message.createdAt)}
                                            </span>
                                        </div>
                                        <p className="text-ink truncate text-sm">{message.topic}</p>
                                        <p className="text-ink-soft line-clamp-2 text-sm">{message.excerpt}</p>
                                        <div className="mt-1.5 flex items-center gap-3">
                                            <StatusBadge status={message.status} label={labels[message.status] ?? message.status} />
                                            <NotesCount count={message.notesCount} />
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                        <Pagination page={messages} />
                    </>
                )}
            </div>
        </AppLayout>
    );
}
