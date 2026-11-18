import { usePrefersReducedMotion } from '@/hooks/use-media-query';
import { type Contact, type Service } from '@/types/site';
import { Link } from '@inertiajs/react';
import { m, useScroll, useTransform } from 'motion/react';
import { useRef, type ReactNode } from 'react';
import { COMPANY_LINKS, EXPLORE_LINKS, SERVICES_INDEX } from './site-nav';
import { MaidoraLogo, SectionLink, Sparkle } from './ui';
import { useIsShown } from './use-site-navigation';

const linkClass = 'text-ink-soft transition-colors hover:text-teal-deep';

function FooterColumn({ title, children, className }: { title: string; children: ReactNode; className?: string }) {
    return (
        <div className={className}>
            <h2 className="text-ink text-xs font-semibold tracking-[0.18em] uppercase">{title}</h2>
            <ul className="mt-5 space-y-3">{children}</ul>
        </div>
    );
}

/** E16: the brand name across the full width, rising into place as the footer arrives. */
function Wordmark() {
    const ref = useRef<HTMLDivElement>(null);
    const reduceMotion = usePrefersReducedMotion();
    const { scrollYProgress } = useScroll({ target: ref, offset: ['start end', 'end end'] });
    const y = useTransform(scrollYProgress, [0, 1], ['45%', '0%']);
    const sparkle = useTransform(scrollYProgress, [0.4, 1], [-90, 0]);

    return (
        <div ref={ref} aria-hidden="true" className="overflow-hidden">
            {/* SVG text: a decorative texture, not copy (keeps contrast checkers out of it). */}
            <m.div style={reduceMotion ? { y: '0%' } : { y }} className="relative mx-auto max-w-[100rem] px-3 select-none">
                <svg viewBox="0 0 1000 190" className="block h-auto w-full">
                    <text x="500" y="168" textAnchor="middle" className="font-display fill-teal-deep/[0.12]" fontSize="232" letterSpacing="-9">
                        MAIDORA
                    </text>
                </svg>
                <m.span
                    style={reduceMotion ? { rotate: 0 } : { rotate: sparkle }}
                    className="text-teal/40 absolute top-[3%] right-[1.5%] inline-flex"
                >
                    <Sparkle className="size-[3vw]" />
                </m.span>
            </m.div>
        </div>
    );
}

/** A Google Maps search for an address (opens the place, with directions one tap away). */
export const mapsUrl = (address: string) => `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(address)}`;

export function SiteFooter({ services, contact, quoteHref }: { services: Service[]; contact: Contact; quoteHref: string }) {
    const shown = useIsShown();
    const quoteLabel =
        quoteHref === '/book' ? 'Get pricing & book online' : quoteHref === '/contact' ? 'Ask us a question' : 'Request a tailored quote';

    return (
        <footer className="bg-linen">
            <div className="mx-auto max-w-7xl px-5 pt-20 pb-10 sm:px-8">
                <div className="grid gap-12 sm:grid-cols-2 lg:grid-cols-12">
                    <div className="sm:col-span-2 lg:col-span-4">
                        <Link href="/" className="inline-block">
                            <MaidoraLogo />
                        </Link>
                        <p className="text-ink-soft mt-6 max-w-xs leading-relaxed">
                            Reliable domestic cleaning across Adelaide and surrounding metropolitan suburbs, tailored to your home, schedule and
                            priorities.
                        </p>
                        <ul className="mt-6 space-y-2">
                            {contact.email && (
                                <li>
                                    <a href={`mailto:${contact.email}`} className={linkClass}>
                                        {contact.email}
                                    </a>
                                </li>
                            )}
                            {contact.phone && (
                                <li>
                                    <a href={`tel:${contact.phone.replace(/\s+/g, '')}`} className={linkClass}>
                                        {contact.phone}
                                    </a>
                                </li>
                            )}
                            <li className="text-ink-soft">
                                {contact.address ? (
                                    <a href={mapsUrl(contact.address)} target="_blank" rel="noopener noreferrer" className={linkClass}>
                                        {contact.address}
                                    </a>
                                ) : (
                                    'Adelaide, South Australia'
                                )}
                            </li>
                            <li className="pt-2">
                                <SectionLink
                                    href={quoteHref}
                                    className="text-teal-deep decoration-teal-deep/30 hover:decoration-teal-deep font-semibold underline underline-offset-4"
                                >
                                    {quoteLabel}
                                </SectionLink>
                            </li>
                        </ul>
                    </div>

                    <FooterColumn title="Services" className="lg:col-span-3">
                        {services.map((service) => (
                            <li key={service.slug}>
                                <Link href={service.path} className={linkClass}>
                                    {service.title}
                                </Link>
                            </li>
                        ))}
                        {shown(SERVICES_INDEX.href) && (
                            <li>
                                <Link href={SERVICES_INDEX.href} className="text-teal-deep font-semibold hover:underline">
                                    All services
                                </Link>
                            </li>
                        )}
                    </FooterColumn>

                    <FooterColumn title="Company" className="lg:col-span-3">
                        {COMPANY_LINKS.filter((link) => shown(link.href)).map((link) => (
                            <li key={link.href}>
                                <Link href={link.href} className={linkClass}>
                                    {link.label}
                                </Link>
                            </li>
                        ))}
                    </FooterColumn>

                    <FooterColumn title="Explore" className="lg:col-span-2">
                        {EXPLORE_LINKS.filter((link) => shown(link.href)).map((link) => (
                            <li key={link.href}>
                                <SectionLink href={link.href} className={linkClass}>
                                    {link.label}
                                </SectionLink>
                            </li>
                        ))}
                    </FooterColumn>
                </div>

                <div className="border-line text-ink-soft mt-16 flex flex-col gap-3 border-t pt-8 text-sm sm:flex-row sm:justify-between">
                    <p>© {new Date().getFullYear()} Maidora Cleaning Services. All rights reserved.</p>
                    <p className="font-display italic">House cleaning in Adelaide, made around your life.</p>
                </div>
            </div>
            <Wordmark />
        </footer>
    );
}
