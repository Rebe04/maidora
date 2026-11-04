import { cn } from '@/lib/utils';
import { type Option } from '@/types/inbox';
import { router } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useEffect, useState } from 'react';

/** One colour per status, shared by every inbox (the "new" of each looks the same). */
const TONES: Record<string, string> = {
    new: 'bg-teal-deep text-white',
    contacted: 'bg-sky-100 text-sky-900',
    reviewing: 'bg-sky-100 text-sky-900',
    quoted: 'bg-amber-100 text-amber-900',
    interview: 'bg-amber-100 text-amber-900',
    won: 'bg-mint text-teal-deep',
    hired: 'bg-mint text-teal-deep',
    replied: 'bg-mint text-teal-deep',
    lost: 'bg-sand text-ink',
    declined: 'bg-sand text-ink',
    archived: 'bg-sand text-ink',
    spam: 'bg-red-50 text-red-800',
    // Bookings.
    pending: 'bg-amber-100 text-amber-900',
    confirmed: 'bg-mint text-teal-deep',
    completed: 'bg-sky-100 text-sky-900',
    cancelled: 'bg-sand text-ink',
    no_show: 'bg-red-50 text-red-800',
};

export function statusTone(status: string): string {
    return TONES[status] ?? 'bg-sand text-ink';
}

export function StatusBadge({ status, label, className }: { status: string; label: string; className?: string }) {
    return (
        <span className={cn('inline-flex shrink-0 items-center rounded-full px-2.5 py-1 text-xs font-semibold', statusTone(status), className)}>
            {label}
        </span>
    );
}

/**
 * A status pill that is also the control to change it: a native select, so it works
 * with a keyboard, a screen reader and a phone's own picker.
 */
export function StatusSelect({
    status,
    statuses,
    url,
    label = 'Status',
    className,
    onChanged,
}: {
    status: string;
    statuses: Option[];
    /** The record's PATCH URL. */
    url: string;
    label?: string;
    className?: string;
    onChanged?: (status: string) => void;
}) {
    // Shows the choice at once (slow mobile data); the server's answer then confirms or restores it.
    const [shown, setShown] = useState(status);
    useEffect(() => setShown(status), [status]);

    const change = (next: string) => {
        setShown(next);
        onChanged?.(next);
        let saved = false;
        router.patch(
            url,
            { status: next },
            { preserveScroll: true, preserveState: true, onSuccess: () => (saved = true), onFinish: () => !saved && setShown(status) },
        );
    };

    return (
        <label className={cn('relative inline-flex', className)}>
            <span className="sr-only">{label}</span>
            <select
                value={shown}
                onChange={(event) => change(event.target.value)}
                className={cn(
                    'focus-visible:outline-teal h-9 cursor-pointer appearance-none rounded-full py-0 pr-8 pl-3.5 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2',
                    statusTone(shown),
                )}
            >
                {statuses.map((option) => (
                    <option key={option.value} value={option.value} className="bg-paper text-ink">
                        {option.label}
                    </option>
                ))}
            </select>
            <ChevronDown aria-hidden="true" className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 opacity-70" />
        </label>
    );
}
