import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast, Toaster } from 'sonner';

/**
 * Turns the server's `flash.success` / `flash.error` messages into toasts. A save the
 * server refuses can flag a field far from its button: the first error becomes a toast
 * and the first flagged field scrolls into view.
 */
export function FlashToaster() {
    const { flash } = usePage<SharedData>().props;

    useEffect(
        () =>
            router.on('error', (event) => {
                const [first] = Object.values(event.detail.errors);
                if (first) toast.error(first);
                // After the form has rendered its errors.
                window.setTimeout(() => document.querySelector('[data-field-error]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100);
            }),
        [],
    );

    useEffect(() => {
        if (flash.success) {
            toast.success(flash.success);
        }

        if (flash.error) {
            toast.error(flash.error);
        }
    }, [flash]);

    return (
        <Toaster
            position="bottom-right"
            toastOptions={{
                classNames: {
                    toast: '!rounded-2xl !border-line !bg-paper !font-sans !text-ink !shadow-[0_18px_40px_-24px_rgba(15,59,53,0.5)]',
                    icon: '!text-teal-deep',
                    error: '[&_[data-icon]]:!text-red-700',
                },
            }}
        />
    );
}
