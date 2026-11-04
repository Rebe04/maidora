import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast, Toaster } from 'sonner';

/** Turns the server's `flash.success` / `flash.error` messages into toasts. */
export function FlashToaster() {
    const { flash } = usePage<SharedData>().props;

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
