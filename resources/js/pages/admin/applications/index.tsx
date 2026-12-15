import { timeAgo } from '@/components/admin/inbox/format';
import { EmptyInbox, ExportLink, NotesCount, Pagination, SearchBox, StatusTabs, useInboxFilters } from '@/components/admin/inbox/inbox-list';
import { StatusBadge } from '@/components/admin/inbox/status';
import { PageHeader } from '@/components/admin/page-header';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type ApplicationRow, type Option, type Paginated, type StatusCounts } from '@/types/inbox';
import { Head, Link } from '@inertiajs/react';
import { Car, FileText } from 'lucide-react';

interface ApplicationsIndexProps {
    filters: { status: string | null; search: string };
    counts: StatusCounts;
    statuses: Option[];
    applications: Paginated<ApplicationRow>;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Job applications', href: '/admin/applications' }];

export default function ApplicationsIndex({ filters, counts, statuses, applications }: ApplicationsIndexProps) {
    const { visit, exportHref } = useInboxFilters('admin.applications.index', filters);
    const labels = Object.fromEntries(statuses.map((status) => [status.value, status.label]));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Job applications" />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader
                    eyebrow="Inbox"
                    title="Job applications"
                    description="People who applied on the Join Our Team page. Applications and CVs are deleted automatically when the retention period ends."
                />

                <div className="mt-8 flex flex-col gap-4">
                    <StatusTabs statuses={statuses} counts={counts} active={filters.status} onChange={(status) => visit({ status })} />
                    <div className="flex flex-wrap items-center gap-2">
                        <SearchBox value={filters.search} onSearch={(search) => visit({ search })} placeholder="Search people or suburbs" />
                        <div className="sm:ml-auto">
                            <ExportLink href={exportHref('admin.applications.export')} />
                        </div>
                    </div>
                </div>

                {counts.all === 0 ? (
                    <EmptyInbox title="No applications yet">Applications from the Join Our Team page will appear here.</EmptyInbox>
                ) : applications.data.length === 0 ? (
                    <EmptyInbox title="No applications match">Try another status or clear the search.</EmptyInbox>
                ) : (
                    <>
                        <ul className="border-line bg-paper divide-line mt-6 divide-y rounded-[1.5rem] border p-1 sm:p-2">
                            {applications.data.map((application) => (
                                <li
                                    key={application.id}
                                    className="focus-within:ring-teal relative flex items-center gap-3 rounded-xl px-3 py-3.5 focus-within:ring-2 sm:gap-4"
                                >
                                    <div className="min-w-0 flex-1">
                                        <Link
                                            href={route('admin.applications.show', application.id)}
                                            className="text-ink hover:text-teal-deep font-semibold after:absolute after:inset-0"
                                        >
                                            {application.name}
                                        </Link>
                                        <p className="text-ink-soft mt-0.5 truncate text-sm">{application.suburb}</p>
                                        <p className="text-ink-soft mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                            <span suppressHydrationWarning>{timeAgo(application.createdAt)}</span>
                                            {application.hasCv && (
                                                <span className="inline-flex items-center gap-1">
                                                    <FileText aria-hidden="true" className="size-3.5" />
                                                    CV
                                                </span>
                                            )}
                                            {application.hasCar && (
                                                <span className="inline-flex items-center gap-1">
                                                    <Car aria-hidden="true" className="size-3.5" />
                                                    Own car
                                                </span>
                                            )}
                                            <NotesCount count={application.notesCount} />
                                        </p>
                                    </div>
                                    <StatusBadge status={application.status} label={labels[application.status] ?? application.status} />
                                </li>
                            ))}
                        </ul>
                        <Pagination page={applications} />
                    </>
                )}
            </div>
        </AppLayout>
    );
}
