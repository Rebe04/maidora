import { formatDateTime } from '@/components/admin/inbox/format';
import { EmptyInbox, Pagination, SearchBox } from '@/components/admin/inbox/inbox-list';
import { PageHeader } from '@/components/admin/page-header';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type Paginated } from '@/types/inbox';
import { Head, Link, router } from '@inertiajs/react';

interface CustomerRow {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    bookings: number;
    upcoming: number;
    lastBookedAt: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Customers', href: '/admin/customers' }];

export default function CustomersIndex({ customers, search }: { customers: Paginated<CustomerRow>; search: string }) {
    const find = (term: string) =>
        router.get(route('admin.customers.index'), term ? { search: term } : {}, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Customers" />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <PageHeader eyebrow="Bookings" title="Customers" description="Everyone who has booked: their details, addresses and bookings." />

                <div className="mt-8">
                    <SearchBox value={search} onSearch={find} placeholder="Search name, email or phone…" />
                </div>

                {customers.data.length === 0 ? (
                    <EmptyInbox title={search ? 'No customers match' : 'No customers yet'}>
                        {search ? 'Try another name, email or phone.' : 'Customers appear here with their first booking.'}
                    </EmptyInbox>
                ) : (
                    <ul className="border-line bg-paper divide-line mt-6 divide-y rounded-[1.5rem] border">
                        {customers.data.map((customer) => (
                            <li key={customer.id} className="relative flex flex-wrap items-center gap-x-4 gap-y-1 p-4 sm:px-5">
                                <div className="min-w-0 flex-1">
                                    <Link
                                        href={route('admin.customers.show', customer.id)}
                                        className="text-ink hover:text-teal-deep block truncate font-semibold after:absolute after:inset-0"
                                    >
                                        {customer.name}
                                    </Link>
                                    <p className="text-ink-soft truncate text-sm">
                                        {customer.email}
                                        {customer.phone && ` · ${customer.phone}`}
                                    </p>
                                </div>
                                <div className="text-ink-soft text-right text-xs">
                                    <p className="text-ink text-sm">
                                        {customer.bookings} {customer.bookings === 1 ? 'booking' : 'bookings'}
                                        {customer.upcoming > 0 && <span className="text-teal-deep"> · {customer.upcoming} upcoming</span>}
                                    </p>
                                    {customer.lastBookedAt && <p>Last booked {formatDateTime(customer.lastBookedAt)}</p>}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                <Pagination page={customers} />
            </div>
        </AppLayout>
    );
}
