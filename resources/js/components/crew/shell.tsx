import { Sparkle } from '@/components/site/ui';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import { type ReactNode } from 'react';

/** The jobs app's frame: its header (with signing out) and the page's confirmation, if any. */
export function CrewShell({ intro, children }: { intro?: ReactNode; children: ReactNode }) {
    const { flash } = usePage<SharedData>().props;

    return (
        <div className="site-root bg-linen text-ink min-h-screen">
            <header className="border-line bg-paper/90 sticky top-0 z-10 border-b backdrop-blur">
                <div className="mx-auto flex max-w-2xl items-center justify-between gap-3 px-4 py-3">
                    <p className="font-display text-ink flex items-center gap-2 text-xl">
                        <Sparkle aria-hidden="true" className="text-teal size-4" />
                        My jobs
                    </p>
                    <button
                        type="button"
                        onClick={() => router.post(route('logout'))}
                        className="text-ink-soft hover:text-ink inline-flex h-10 cursor-pointer items-center gap-1.5 text-sm font-medium"
                    >
                        <LogOut aria-hidden="true" className="size-4" />
                        Sign out
                    </button>
                </div>
            </header>

            <main className="mx-auto max-w-2xl px-4 py-6">
                {intro}
                {flash.success && (
                    <p role="status" className="bg-mint text-ink mt-4 rounded-2xl px-4 py-3 text-sm">
                        {flash.success}
                    </p>
                )}
                {children}
            </main>
        </div>
    );
}
