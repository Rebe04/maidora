import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

/** A titled group of fields: description on the left, fields on the right (stacked on mobile). */
export function FormSection({ title, description, children }: { title: string; description: string; children: ReactNode }) {
    return (
        <section className="border-line grid gap-6 border-b py-8 last:border-b-0 lg:grid-cols-3">
            <div>
                <h2 className="font-display text-ink text-xl">{title}</h2>
                <p className="text-ink-soft mt-1 text-sm leading-relaxed">{description}</p>
            </div>
            <div className="grid content-start gap-5 sm:grid-cols-2 lg:col-span-2">{children}</div>
        </section>
    );
}

export function Field({
    id,
    label,
    error,
    hint,
    counter,
    children,
    wide,
}: {
    id: string;
    label: string;
    error?: string;
    hint?: ReactNode;
    /** Shows "12/60" next to the label, red when over the limit. */
    counter?: { value: string; max: number };
    children: ReactNode;
    wide?: boolean;
}) {
    const over = counter ? counter.value.length > counter.max : false;

    return (
        <div className={wide ? 'sm:col-span-2' : undefined}>
            <div className="flex items-baseline justify-between gap-3">
                <Label htmlFor={id}>{label}</Label>
                {counter && (
                    <span className={cn('text-xs tabular-nums', over ? 'font-semibold text-red-700' : 'text-ink-soft')}>
                        {counter.value.length}/{counter.max}
                    </span>
                )}
            </div>
            <div className="mt-2">{children}</div>
            {hint && !error && <p className="text-ink-soft mt-1.5 text-xs">{hint}</p>}
            <InputError message={error} className="mt-1.5" />
        </div>
    );
}
