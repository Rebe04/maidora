import { riseStep, RiseWords } from '@/components/site/motion';
import { Eyebrow, SiteButton, Sparkle } from '@/components/site/ui';
import { useQuoteHref } from '@/components/site/use-site-navigation';
import SiteLayout from '@/layouts/site-layout';
import { type Contact, type Service } from '@/types/site';
import { Head, Link } from '@inertiajs/react';

interface ErrorProps {
    status: 403 | 404 | 500 | 503;
    services: Service[];
    contact: Contact;
}

/** Error copy lives in code, not the CMS: these pages must render even when the database can't. */
const COPY: Record<ErrorProps['status'], { title: string; body: string }> = {
    403: {
        title: 'This room is off limits',
        body: 'You don’t have permission to see this page. If you think you should, sign in with the right account or get in touch.',
    },
    404: {
        title: 'This page has been tidied away',
        body: 'The page you’re looking for has moved or no longer exists. One of these should get you back on track.',
    },
    500: {
        title: 'Something went wrong on our side',
        body: 'Sorry about that. We’ve been notified, so please try again in a moment.',
    },
    503: {
        title: 'We’re giving the site a quick tidy',
        body: 'Maidora will be back online shortly. Thanks for your patience.',
    },
};

export default function Error({ status, services, contact }: ErrorProps) {
    const copy = COPY[status] ?? COPY[500];
    const quoteHref = useQuoteHref('/#quote');

    return (
        <SiteLayout services={services} contact={contact}>
            <Head title={`${copy.title} | Maidora`}>
                <meta head-key="robots" name="robots" content="noindex" />
            </Head>

            <section className="relative overflow-clip">
                <div className="mx-auto grid max-w-7xl items-center gap-12 px-5 pt-16 pb-24 sm:px-8 lg:grid-cols-12 lg:pt-24 lg:pb-32">
                    <div className="lg:col-span-7">
                        <div className="rise-in">
                            <Eyebrow>Error {status}</Eyebrow>
                        </div>
                        <h1 className="font-display text-ink mt-6 text-[clamp(2.6rem,6vw,5.2rem)] leading-[0.98] tracking-[-0.03em] text-balance">
                            <RiseWords text={copy.title} />
                        </h1>
                        <p className="rise-in text-ink-soft mt-7 max-w-xl text-lg leading-relaxed" style={riseStep(2)}>
                            {copy.body}
                        </p>
                        <div className="rise-in mt-10 flex flex-wrap items-center gap-3" style={riseStep(3)}>
                            <SiteButton href="/" inertia>
                                Back to home
                            </SiteButton>
                            <SiteButton href="/services" variant="secondary" arrow={false} inertia>
                                Our services
                            </SiteButton>
                        </div>
                        <p className="rise-in text-ink-soft mt-8 text-sm" style={riseStep(4)}>
                            Looking for a price?{' '}
                            <a href={quoteHref} className="text-teal-deep font-semibold underline underline-offset-4">
                                Request a quote
                            </a>{' '}
                            or{' '}
                            <Link href="/contact" className="text-teal-deep font-semibold underline underline-offset-4">
                                contact us
                            </Link>
                            .
                        </p>
                    </div>

                    <div aria-hidden="true" className="relative mx-auto flex aspect-square w-full max-w-sm items-center justify-center lg:col-span-5">
                        <div className="bg-mint/70 absolute inset-[12%] rounded-full" />
                        <Sparkle className="error-sparkle text-teal-deep relative size-[55%]" />
                        <Sparkle className="error-sparkle-small text-teal absolute top-[14%] right-[16%] size-[12%]" />
                        <Sparkle className="error-sparkle-small text-teal/60 absolute bottom-[18%] left-[14%] size-[8%] [animation-delay:-2s]" />
                        <span className="font-display text-teal-deep/15 absolute -bottom-2 text-[7rem] leading-none italic tabular-nums">
                            {status}
                        </span>
                    </div>
                </div>
            </section>
        </SiteLayout>
    );
}
