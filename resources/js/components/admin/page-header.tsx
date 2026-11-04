import { type ReactNode } from 'react';

/** The standard admin page heading: small eyebrow, display title, optional description and actions. */
export function PageHeader({
    eyebrow,
    title,
    description,
    actions,
}: {
    eyebrow: string;
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
}) {
    return (
        <header className="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p className="text-teal-deep text-xs font-semibold tracking-[0.18em] uppercase">{eyebrow}</p>
                <h1 className="font-display text-ink mt-2 text-4xl">{title}</h1>
                {description && <p className="text-ink-soft mt-2 max-w-xl">{description}</p>}
            </div>
            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </header>
    );
}
