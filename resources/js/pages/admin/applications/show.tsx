import { formatDate } from '@/components/admin/inbox/format';
import { BackLink, ContactActions, DeleteRecord, DetailList, NotesPanel, Panel, Received } from '@/components/admin/inbox/record';
import { StatusSelect } from '@/components/admin/inbox/status';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type ApplicationDetail, type Note, type Option } from '@/types/inbox';
import { Head } from '@inertiajs/react';
import { Check, Download, FileText, Minus } from 'lucide-react';

interface ApplicationShowProps {
    application: ApplicationDetail;
    notes: Note[];
    statuses: Option[];
    days: Record<string, string>;
    slots: Record<string, string>;
}

const yesNo = (value: boolean) => (value ? 'Yes' : 'No');

/** The week at a glance: a tick where the applicant is available. */
function Availability({
    availability,
    days,
    slots,
}: {
    availability: Record<string, string[]>;
    days: Record<string, string>;
    slots: Record<string, string>;
}) {
    return (
        <table className="w-full table-fixed text-sm">
            <caption className="sr-only">Availability by day</caption>
            <thead>
                <tr>
                    <th scope="col" className="sr-only">
                        Day
                    </th>
                    {Object.entries(slots).map(([slot, label]) => (
                        <th key={slot} scope="col" className="text-ink-soft pb-2 text-center text-xs font-semibold capitalize">
                            {label}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {Object.entries(days).map(([day, label]) => (
                    <tr key={day} className="border-line border-t">
                        <th scope="row" className="text-ink py-2 text-left font-medium">
                            <span className="sm:hidden">{label.slice(0, 3)}</span>
                            <span className="hidden sm:inline">{label}</span>
                        </th>
                        {Object.keys(slots).map((slot) => {
                            const available = availability[day]?.includes(slot) ?? false;

                            return (
                                <td key={slot} className="py-1.5 text-center">
                                    <span
                                        className={cn(
                                            'inline-flex size-8 items-center justify-center rounded-full',
                                            available ? 'bg-teal-deep text-white' : 'bg-linen text-ink-soft/60',
                                        )}
                                    >
                                        {available ? (
                                            <Check aria-hidden="true" className="size-4" />
                                        ) : (
                                            <Minus aria-hidden="true" className="size-4" />
                                        )}
                                        <span className="sr-only">{available ? 'Available' : 'Not available'}</span>
                                    </span>
                                </td>
                            );
                        })}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

export default function ApplicationShow({ application, notes, statuses, days, slots }: ApplicationShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Job applications', href: route('admin.applications.index') },
        { title: application.name, href: route('admin.applications.show', application.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${application.name} · Job application`} />

            <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-8">
                <BackLink href={route('admin.applications.index')} label="Job applications" />

                <header className="mt-4 flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <p className="text-teal-deep text-xs font-semibold tracking-[0.18em] uppercase">Job application</p>
                        <h1 className="font-display text-ink mt-2 text-3xl break-words sm:text-4xl">{application.name}</h1>
                        <p className="text-ink-soft mt-1 text-sm">
                            <Received at={application.createdAt} />
                        </p>
                    </div>
                    <StatusSelect
                        status={application.status}
                        statuses={statuses}
                        url={route('admin.applications.update', application.id)}
                        label="Status"
                        className="[&_select]:h-11 [&_select]:text-base"
                    />
                </header>

                <div className="mt-6">
                    <ContactActions
                        name={application.name}
                        email={application.email}
                        phone={application.phone}
                        subject="Your application to work with Maidora"
                    />
                </div>

                <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-5">
                    <div className="flex flex-col gap-6 lg:col-span-3">
                        <Panel title="About them">
                            <DetailList
                                items={[
                                    ['Suburb', application.suburb],
                                    ['Right to work in Australia', yesNo(application.rightToWork)],
                                    ['Driver licence', yesNo(application.hasLicence)],
                                    ['Own car', yesNo(application.hasCar)],
                                    ['Police check', application.policeCheck],
                                    [
                                        'Experience',
                                        application.experience ? <span className="whitespace-pre-line">{application.experience}</span> : null,
                                    ],
                                ]}
                            />
                        </Panel>

                        <Panel title="Availability">
                            <Availability availability={application.availability} days={days} slots={slots} />
                        </Panel>

                        <NotesPanel notes={notes} inbox="applications" id={application.id} />
                    </div>

                    <div className="flex flex-col gap-6 lg:col-span-2">
                        <Panel title="CV">
                            {application.cv ? (
                                <a
                                    href={application.cv.url}
                                    className="border-line hover:border-teal/60 flex items-center gap-3 rounded-2xl border p-3 transition-colors"
                                >
                                    <span className="bg-mint text-teal-deep flex size-10 shrink-0 items-center justify-center rounded-xl">
                                        <FileText aria-hidden="true" className="size-5" />
                                    </span>
                                    <span className="text-ink min-w-0 flex-1 truncate text-sm font-semibold">
                                        <span className="sr-only">Download </span>
                                        {application.cv.name}
                                    </span>
                                    <Download aria-hidden="true" className="text-teal-deep size-4 shrink-0" />
                                </a>
                            ) : (
                                <p className="text-ink-soft text-sm">No CV attached.</p>
                            )}
                            <p className="text-ink-soft mt-3 text-xs">
                                This application and its CV are deleted automatically on {formatDate(application.deletesOn)}.
                            </p>
                        </Panel>

                        <div className="px-1">
                            <DeleteRecord url={route('admin.applications.destroy', application.id)} what="application" />
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
