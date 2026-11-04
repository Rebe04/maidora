import { BackLink, ContactActions, DeleteRecord, DetailList, NotesPanel, Panel, Received } from '@/components/admin/inbox/record';
import { StatusSelect } from '@/components/admin/inbox/status';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type MessageDetail, type Note, type Option } from '@/types/inbox';
import { Head, router } from '@inertiajs/react';
import { Archive, Check, ExternalLink } from 'lucide-react';

interface MessageShowProps {
    message: MessageDetail;
    notes: Note[];
    statuses: Option[];
}

export default function MessageShow({ message, notes, statuses }: MessageShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Messages', href: route('admin.messages.index') },
        { title: message.name, href: route('admin.messages.show', message.id) },
    ];
    const mark = (status: string) => router.patch(route('admin.messages.update', message.id), { status }, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${message.name} · Message`} />

            <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-8">
                <BackLink href={route('admin.messages.index')} label="Messages" />

                <header className="mt-4 flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <p className="text-teal-deep text-xs font-semibold tracking-[0.18em] uppercase">{message.topic}</p>
                        <h1 className="font-display text-ink mt-2 text-3xl break-words sm:text-4xl">{message.name}</h1>
                        <p className="text-ink-soft mt-1 text-sm">
                            <Received at={message.createdAt} />
                        </p>
                    </div>
                    <StatusSelect
                        status={message.status}
                        statuses={statuses}
                        url={route('admin.messages.update', message.id)}
                        label="Status"
                        className="[&_select]:h-11 [&_select]:text-base"
                    />
                </header>

                <div className="mt-6 flex flex-col gap-6">
                    <Panel>
                        <p className="text-ink text-[1.05rem] leading-relaxed break-words whitespace-pre-line">{message.message}</p>
                        <div className="border-line mt-6 flex flex-wrap gap-2 border-t pt-5">
                            {message.status !== 'replied' && (
                                <Button type="button" variant="outline" onClick={() => mark('replied')} className="h-10 rounded-full px-4">
                                    <Check aria-hidden="true" />
                                    Mark as replied
                                </Button>
                            )}
                            {message.status !== 'archived' && (
                                <Button type="button" variant="outline" onClick={() => mark('archived')} className="h-10 rounded-full px-4">
                                    <Archive aria-hidden="true" />
                                    Archive
                                </Button>
                            )}
                        </div>
                    </Panel>

                    <ContactActions name={message.name} email={message.email} phone={message.phone} subject={`Re: ${message.topic}`} />

                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <Panel title="Details">
                            <DetailList
                                items={[
                                    ['Email', message.email],
                                    ['Phone', message.phone],
                                    [
                                        'Sent from',
                                        message.sourceUrl ? (
                                            <a
                                                key="source"
                                                href={message.sourceUrl}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="text-teal-deep inline-flex items-center gap-1 break-all hover:underline"
                                            >
                                                {message.sourceUrl.replace(/^https?:\/\/[^/]+/i, '') || '/'}
                                                <ExternalLink aria-hidden="true" className="size-3.5 shrink-0" />
                                            </a>
                                        ) : null,
                                    ],
                                ]}
                            />
                        </Panel>
                        <NotesPanel notes={notes} inbox="messages" id={message.id} />
                    </div>

                    <div className="px-1">
                        <DeleteRecord url={route('admin.messages.destroy', message.id)} what="message" />
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
