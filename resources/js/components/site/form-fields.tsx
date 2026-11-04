import { AnimatePresence, m } from 'motion/react';

/** Shared look of the public forms (quote, contact, careers). */
export const labelClass = 'text-sm font-semibold text-ink';

export const inputClass =
    'mt-2 block h-12 w-full rounded-xl border border-line bg-linen/60 px-4 text-[0.98rem] text-ink placeholder:text-ink-soft/60 transition-colors focus:border-teal-deep focus:bg-paper focus:outline-none focus:ring-2 focus:ring-teal/25';

export const textareaClass =
    'mt-2 block w-full rounded-xl border border-line bg-linen/60 px-4 py-3 text-[0.98rem] leading-relaxed text-ink placeholder:text-ink-soft/60 transition-colors focus:border-teal-deep focus:bg-paper focus:outline-none focus:ring-2 focus:ring-teal/25';

export function FieldError({ message, id }: { message?: string; id?: string }) {
    return (
        <AnimatePresence>
            {message && (
                <m.p
                    id={id}
                    initial={{ opacity: 0, y: -4 }}
                    animate={{ opacity: 1, y: 0 }}
                    exit={{ opacity: 0 }}
                    transition={{ duration: 0.25 }}
                    className="mt-2 text-sm text-red-700"
                >
                    {message}
                </m.p>
            )}
        </AnimatePresence>
    );
}
