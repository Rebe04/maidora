import { riseStep, RiseWords } from '@/components/site/motion';
import { usePagePreview } from '@/components/site/preview';
import { headingAnchors, RichText } from '@/components/site/rich-text';
import { Eyebrow, SiteButton, Sparkle } from '@/components/site/ui';
import SiteLayout from '@/layouts/site-layout';
import { type ContentImages, type PageSeo, type PrivacyContent } from '@/types/content';
import { type Contact, type Service } from '@/types/site';
import { Head } from '@inertiajs/react';
import { Mail, Phone } from 'lucide-react';
import { useMemo } from 'react';

interface PrivacyProps {
    content: PrivacyContent;
    images: ContentImages;
    seo: PageSeo;
    services: Service[];
    contact: Contact;
    /** When the policy was last published. */
    updatedAt: string | null;
    preview?: boolean;
}

/** Ids the page itself uses; a policy heading never takes one. */
const PAGE_IDS = ['main', 'policy', 'privacy-contact', 'quote'] as const;

const formatDate = (iso: string) => new Intl.DateTimeFormat('en-AU', { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(iso));

export default function Privacy({ content: published, images, seo, services, contact, updatedAt, preview = false }: PrivacyProps) {
    const { content } = usePagePreview(published, images, preview);
    // The same anchors `RichText anchors` puts on the headings.
    const toc = useMemo(() => headingAnchors(content.body.text, PAGE_IDS).filter((anchor) => anchor.id !== null), [content.body.text]);

    return (
        <SiteLayout services={services} contact={contact}>
            <Head title={seo.title}>
                <meta head-key="description" name="description" content={seo.description} />
            </Head>

            <section className="border-line/70 border-b">
                <div className="mx-auto max-w-7xl px-5 pt-14 pb-16 sm:px-8 lg:pt-20 lg:pb-20">
                    <div className="rise-in">
                        <Eyebrow>{content.hero.eyebrow}</Eyebrow>
                    </div>
                    <h1 className="font-display text-ink mt-6 max-w-4xl text-[clamp(2.6rem,6vw,5.25rem)] leading-[0.98] tracking-[-0.025em]">
                        <RiseWords text={content.hero.title} />
                    </h1>
                    <p className="rise-in text-ink-soft mt-7 max-w-2xl text-lg leading-relaxed" style={riseStep(2)}>
                        {content.hero.intro}
                    </p>
                    {updatedAt && (
                        <p className="rise-in text-teal-deep mt-6 text-sm font-semibold" style={riseStep(3)}>
                            Last updated <time dateTime={updatedAt}>{formatDate(updatedAt)}</time>
                        </p>
                    )}
                </div>
            </section>

            <div className="mx-auto grid max-w-7xl gap-12 px-5 py-16 sm:px-8 lg:grid-cols-12 lg:gap-10 lg:py-24">
                {toc.length > 1 && (
                    <nav aria-label="On this page" className="lg:col-span-3">
                        <div className="lg:sticky lg:top-28">
                            <p className="text-ink text-xs font-semibold tracking-[0.18em] uppercase">On this page</p>
                            <ol className="border-line mt-4 space-y-2.5 border-l pl-4 text-sm">
                                {toc.map(({ label, id }) => (
                                    <li key={id}>
                                        <a href={`#${id}`} className="text-ink-soft hover:text-teal-deep transition-colors">
                                            {label}
                                        </a>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </nav>
                )}

                <div id="policy" className={toc.length > 1 ? 'lg:col-span-8 lg:col-start-5' : 'lg:col-span-8 lg:col-start-3'}>
                    <RichText doc={content.body.text} anchors reservedIds={PAGE_IDS} className="[&_h2]:scroll-mt-28" />

                    <aside id="privacy-contact" className="bg-teal-night text-linen relative mt-16 overflow-hidden rounded-[2rem] p-8 sm:p-10">
                        <Sparkle aria-hidden="true" className="absolute -top-10 -right-10 size-48 text-white/[0.06]" />
                        <h2 className="font-display relative text-3xl text-white">{content.contact.title}</h2>
                        <p className="text-linen/80 relative mt-3 max-w-xl leading-relaxed">{content.contact.body}</p>
                        <div className="relative mt-7 flex flex-wrap items-center gap-x-6 gap-y-3">
                            {contact.email && (
                                <a
                                    href={`mailto:${contact.email}`}
                                    className="hover:text-mint inline-flex items-center gap-2 font-semibold text-white"
                                >
                                    <Mail aria-hidden="true" className="text-mint size-4" />
                                    {contact.email}
                                </a>
                            )}
                            {contact.phone && (
                                <a
                                    href={`tel:${contact.phone.replace(/\s+/g, '')}`}
                                    className="hover:text-mint inline-flex items-center gap-2 font-semibold text-white"
                                >
                                    <Phone aria-hidden="true" className="text-mint size-4" />
                                    {contact.phone}
                                </a>
                            )}
                            <SiteButton href="/contact" variant="light" className="h-11 px-5 text-sm">
                                Contact us
                            </SiteButton>
                        </div>
                    </aside>
                </div>
            </div>
        </SiteLayout>
    );
}
