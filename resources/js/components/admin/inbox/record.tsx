import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { type Note } from '@/types/inbox';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Copy, Mail, MessageSquareText, Phone, Trash2 } from 'lucide-react';
import { type FormEventHandler, type ReactNode } from 'react';
import { toast } from 'sonner';
import { formatDateTime, timeAgo } from './format';

/** "← Quotes": back to the list. */
export function BackLink({ href, label }: { href: string; label: string }) {
    return (
        <Link href={href} className="text-ink-soft hover:text-teal-deep inline-flex items-center gap-1.5 text-sm font-medium">
            <ArrowLeft aria-hidden="true" className="size-4" />
            {label}
        </Link>
    );
}

/** A white card with an optional heading, the building block of a record's page. */
export function Panel({ title, children, className, actions }: { title?: string; children: ReactNode; className?: string; actions?: ReactNode }) {
    return (
        <section className={cn('border-line bg-paper rounded-[1.5rem] border p-5 sm:p-6', className)}>
            {(title || actions) && (
                <div className="mb-4 flex items-center justify-between gap-3">
                    {title && <h2 className="font-display text-ink text-xl">{title}</h2>}
                    {actions}
                </div>
            )}
            {children}
        </section>
    );
}

/** Label/value rows; empty values show a dash so the layout stays put. */
export function DetailList({ items }: { items: [string, ReactNode][] }) {
    return (
        <dl className="divide-line divide-y">
            {items.map(([label, value]) => (
                <div key={label} className="grid grid-cols-[minmax(7rem,38%)_1fr] gap-3 py-2.5 text-sm">
                    <dt className="text-ink-soft">{label}</dt>
                    <dd className="text-ink min-w-0 break-words">{value === null || value === undefined || value === '' ? '—' : value}</dd>
                </div>
            ))}
        </dl>
    );
}

async function copy(text: string, what: string) {
    try {
        await navigator.clipboard.writeText(text);
        toast.success(`${what} copied.`);
    } catch {
        toast.error(`Couldn’t copy the ${what.toLowerCase()}.`);
    }
}

/** Big, thumb-friendly ways to reach the person: call, text, email, or copy the details. */
export function ContactActions({ name, email, phone, subject }: { name: string; email: string; phone: string | null; subject: string }) {
    const dial = phone?.replace(/[^\d+]/g, '');
    const firstName = name.split(' ')[0];
    const action =
        'inline-flex h-11 min-w-0 items-center justify-center gap-2 rounded-full px-4 text-sm font-semibold whitespace-nowrap transition-colors';

    return (
        <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
            {dial && (
                <a href={`tel:${dial}`} className={cn(action, 'bg-teal-deep hover:bg-teal-night text-white')}>
                    <Phone aria-hidden="true" className="size-4 shrink-0" />
                    <span className="truncate">Call {firstName}</span>
                </a>
            )}
            {dial && (
                <a href={`sms:${dial}`} className={cn(action, 'border-line text-ink hover:border-teal/60 border')}>
                    <MessageSquareText aria-hidden="true" className="size-4" />
                    Text
                </a>
            )}
            <a
                href={`mailto:${encodeURIComponent(email)}?subject=${encodeURIComponent(subject)}`}
                className={cn(action, dial ? 'border-line text-ink hover:border-teal/60 border' : 'bg-teal-deep hover:bg-teal-night text-white')}
            >
                <Mail aria-hidden="true" className="size-4" />
                Email
            </a>
            <button
                type="button"
                onClick={() => copy(email, 'Email')}
                className={cn(action, 'border-line text-ink hover:border-teal/60 cursor-pointer border')}
            >
                <Copy aria-hidden="true" className="size-4" />
                Copy email
            </button>
            {phone && (
                <button
                    type="button"
                    onClick={() => copy(phone, 'Phone')}
                    className={cn(action, 'border-line text-ink hover:border-teal/60 cursor-pointer border')}
                >
                    <Copy aria-hidden="true" className="size-4" />
                    Copy phone
                </button>
            )}
        </div>
    );
}

/** Internal notes: anyone on the team adds them; the author or the owner deletes them. */
export function NotesPanel({
    notes,
    inbox,
    id,
}: {
    notes: Note[];
    inbox: 'quotes' | 'messages' | 'applications' | 'bookings' | 'customers';
    id: number;
}) {
    const { auth } = usePage<SharedData>().props;
    // A booking's notes go to its cleaner unless unticked (the office's notes for them, and their replies, show on "My jobs").
    const shareable = inbox === 'bookings';
    const { data, setData, post, processing, errors, reset } = useForm({ body: '', for_crew: shareable });

    const add: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('admin.notes.store', { inbox, id }), { preserveScroll: true, onSuccess: () => reset('body') });
    };

    const remove = (note: Note) => {
        if (!window.confirm('Delete this note?')) return;
        router.delete(route('admin.notes.destroy', note.id), { preserveScroll: true });
    };

    return (
        <Panel title="Notes">
            <form onSubmit={add}>
                <label htmlFor="note-body" className="sr-only">
                    Add a note
                </label>
                <Textarea
                    id="note-body"
                    value={data.body}
                    onChange={(event) => setData('body', event.target.value)}
                    placeholder={shareable && data.for_crew ? 'Add a note… the cleaner sees it too' : 'Add a note… only the office sees it'}
                    maxLength={5000}
                    aria-invalid={errors.body ? true : undefined}
                    aria-describedby={errors.body ? 'note-error' : undefined}
                    className="bg-linen min-h-20"
                />
                {errors.body && (
                    <p id="note-error" className="mt-1.5 text-sm text-red-700">
                        {errors.body}
                    </p>
                )}
                <div className="mt-2 flex items-center justify-end gap-3">
                    {shareable && (
                        <label className="text-ink mr-auto flex items-center gap-2 text-sm">
                            <Checkbox checked={data.for_crew} onCheckedChange={(value) => setData('for_crew', value === true)} />
                            The cleaner sees this
                        </label>
                    )}
                    <Button type="submit" disabled={processing || data.body.trim() === ''} className="h-10 rounded-full px-5">
                        Add note
                    </Button>
                </div>
            </form>

            {notes.length > 0 && (
                <ul className="divide-line mt-4 divide-y">
                    {notes.map((note) => (
                        <li key={note.id} className="py-3">
                            <div className="flex items-start justify-between gap-3">
                                <p className="text-ink min-w-0 text-sm break-words whitespace-pre-line">{note.body}</p>
                                {(note.userId === auth.user.id || auth.can.manageSettings) && (
                                    <button
                                        type="button"
                                        onClick={() => remove(note)}
                                        aria-label="Delete note"
                                        className="text-ink-soft -m-1 shrink-0 cursor-pointer rounded-full p-1.5 hover:text-red-700"
                                    >
                                        <Trash2 aria-hidden="true" className="size-4" />
                                    </button>
                                )}
                            </div>
                            <p className="text-ink-soft mt-1 text-xs">
                                {note.author ?? 'Former team member'} ·{' '}
                                <time dateTime={note.createdAt} title={formatDateTime(note.createdAt)} suppressHydrationWarning>
                                    {timeAgo(note.createdAt)}
                                </time>
                                {note.forCrew && ' · the cleaner sees this'}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

/** Owner only: permanently deletes the record (personal data), after a confirmation. */
export function DeleteRecord({ url, what }: { url: string; what: string }) {
    const { auth } = usePage<SharedData>().props;
    if (!auth.can.deleteContent) return null;

    const destroy = () => {
        if (!window.confirm(`Delete this ${what}? This can’t be undone.`)) return;
        router.delete(url);
    };

    return (
        <button
            type="button"
            onClick={destroy}
            className="inline-flex cursor-pointer items-center gap-1.5 text-sm font-medium text-red-700 hover:underline"
        >
            <Trash2 aria-hidden="true" className="size-4" />
            Delete {what}
        </button>
    );
}

/** "Received 3 hours ago · 21 Oct 2026, 3:05 pm". */
export function Received({ at }: { at: string }) {
    return (
        <span suppressHydrationWarning>
            Received {timeAgo(at)} · {formatDateTime(at)}
        </span>
    );
}
