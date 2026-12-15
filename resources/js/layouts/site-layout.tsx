import { BrandIntro } from '@/components/site/brand-intro';
import { MotionProvider } from '@/components/site/motion';
import { SiteFooter } from '@/components/site/site-footer';
import { SiteHeader } from '@/components/site/site-header';
import { DuotoneFilter } from '@/components/site/site-image';
import { SmoothScroll } from '@/components/site/smooth-scroll';
import { useQuoteHref } from '@/components/site/use-site-navigation';
import { type Contact, type Service } from '@/types/site';
import { usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useState, type ReactNode } from 'react';

/** A one-off note from the server (e.g. a form that expired before it was sent), shown under the header. */
function SiteNotice() {
    const flash = usePage<{ flash?: { error?: string | null } }>().props.flash;
    // Compared by object: each response brings a new `flash`, so the same message twice still shows.
    const [dismissed, setDismissed] = useState<object | null>(null);
    const error = flash?.error;

    if (!error || dismissed === flash) return null;

    return (
        <div role="alert" className="bg-teal-night text-linen">
            <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-5 py-3 text-sm sm:px-8">
                <p>{error}</p>
                <button
                    type="button"
                    onClick={() => setDismissed(flash)}
                    className="focus-visible:outline-mint flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-full hover:bg-white/10 focus-visible:outline-2"
                >
                    <X aria-hidden="true" className="size-4" />
                    <span className="sr-only">Dismiss</span>
                </button>
            </div>
        </div>
    );
}

interface SiteLayoutProps {
    children: ReactNode;
    services: Service[];
    contact: Contact;
    /** The page has the quote form (`#quote`); elsewhere quote links go to the home page's. */
    quoteOnPage?: boolean;
}

export default function SiteLayout({ children, services, contact, quoteOnPage = false }: SiteLayoutProps) {
    const quoteHref = useQuoteHref(quoteOnPage ? '#quote' : '/#quote');

    return (
        <MotionProvider>
            <SmoothScroll>
                <div className="site-root bg-linen text-ink min-h-screen">
                    <DuotoneFilter />
                    <BrandIntro />
                    <a
                        href="#main"
                        className="focus:bg-ink sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:rounded-full focus:px-5 focus:py-3 focus:text-white"
                    >
                        Skip to content
                    </a>
                    <SiteHeader services={services} quoteHref={quoteHref} contact={contact} />
                    <SiteNotice />
                    <main id="main">{children}</main>
                    <SiteFooter services={services} contact={contact} quoteHref={quoteHref} />
                </div>
            </SmoothScroll>
        </MotionProvider>
    );
}
