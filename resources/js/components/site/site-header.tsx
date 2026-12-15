import { cn } from '@/lib/utils';
import { type Contact, type Service } from '@/types/site';
import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, ArrowUpRight, ChevronDown, Menu, Phone, X } from 'lucide-react';
import { AnimatePresence, m, useMotionValueEvent, useScroll } from 'motion/react';
import { useEffect, useRef, useState, type KeyboardEvent as ReactKeyboardEvent, type PointerEvent as ReactPointerEvent } from 'react';
import { useOnlineBooking } from './booking/links';
import { EASE_OUT, fadeUp, SPRING, stagger } from './motion';
import { selectQuoteService, withQuoteService } from './quote-events';
import { SERVICE_ICONS } from './service-icons';
import { SiteImage } from './site-image';
import { ABOUT_LINKS, BLOG, isCurrent, JOIN, pathOf, PRICES, SERVICES_INDEX, type NavLink } from './site-nav';
import { useLenis } from './smooth-scroll';
import { MaidoraLogo, SectionLink, SiteButton } from './ui';
import { useIsShown } from './use-site-navigation';

type MenuKey = 'services' | 'about';

const navItemClass =
    'text-ink-soft hover:text-ink relative flex items-center gap-1 rounded-full px-4 py-2 text-[0.95rem] font-medium transition-colors';

/**
 * E12: the Services mega-menu. The list sits on the left; the photo on the
 * right crossfades to whichever service is hovered or focused. The panel comes
 * after the whole bar in the DOM, so Tab is routed by hand: off its first link
 * back to the Services button, off its last link on to the next nav item.
 */
function ServicesPanel({
    services,
    quoteHref,
    onNavigate,
    onTabOut,
}: {
    services: Service[];
    quoteHref: string;
    onNavigate: () => void;
    onTabOut: (direction: 'back' | 'forward') => void;
}) {
    const shown = useIsShown();
    const [preview, setPreview] = useState(0);
    const current = services[preview];

    const onKeyDown = (event: ReactKeyboardEvent<HTMLDivElement>) => {
        if (event.key !== 'Tab') return;
        const links = event.currentTarget.querySelectorAll<HTMLElement>('a[href]');
        const edge = event.shiftKey ? links[0] : links[links.length - 1];
        if (document.activeElement !== edge) return;
        event.preventDefault();
        onTabOut(event.shiftKey ? 'back' : 'forward');
    };

    return (
        <m.div
            id="services-menu"
            onKeyDown={onKeyDown}
            initial={{ opacity: 0, y: -8 }}
            animate={{ opacity: 1, y: 0 }}
            exit={{ opacity: 0, y: -8, transition: { duration: 0.15 } }}
            transition={{ duration: 0.3, ease: EASE_OUT }}
            className="border-line/80 bg-paper absolute inset-x-0 top-full border-y shadow-[0_30px_60px_-40px_rgba(15,59,53,0.45)]"
        >
            <div className="mx-auto grid max-w-7xl gap-10 px-8 py-8 lg:grid-cols-12">
                <div className="lg:col-span-7">
                    <p className="text-ink-soft text-xs font-semibold tracking-[0.18em] uppercase">Cleaning services</p>
                    <ul className="mt-4 grid gap-1 sm:grid-cols-2">
                        {services.map((service, index) => {
                            const Icon = SERVICE_ICONS[service.icon];

                            return (
                                <li key={service.slug}>
                                    <Link
                                        href={service.path}
                                        onMouseEnter={() => setPreview(index)}
                                        onFocus={() => setPreview(index)}
                                        onClick={onNavigate}
                                        className={cn(
                                            'group focus-visible:outline-teal flex items-start gap-4 rounded-2xl p-4 transition-colors focus-visible:outline-2',
                                            preview === index ? 'bg-mint' : 'hover:bg-linen',
                                        )}
                                    >
                                        <span className="bg-paper text-teal-deep flex size-10 shrink-0 items-center justify-center rounded-xl">
                                            <Icon aria-hidden="true" className="size-5" strokeWidth={1.75} />
                                        </span>
                                        <span>
                                            <span className="font-display text-ink block text-xl leading-tight">{service.title}</span>
                                            <span className="text-teal-deep mt-1 block text-xs font-semibold tracking-[0.14em] uppercase">
                                                {service.tag}
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                    <div className="border-line mt-5 flex flex-wrap items-center gap-x-6 gap-y-2 border-t pt-5 text-sm font-semibold">
                        {shown(SERVICES_INDEX.href) && (
                            <Link
                                href={SERVICES_INDEX.href}
                                onClick={onNavigate}
                                className="text-teal-deep inline-flex items-center gap-1.5 hover:underline"
                            >
                                Compare all services <ArrowRight aria-hidden="true" className="size-4" />
                            </Link>
                        )}
                        <SectionLink
                            href={withQuoteService(quoteHref, 'unsure')}
                            onClick={() => {
                                // Preselects "not sure": by event on pages with the quote form, through the URL on the home page's.
                                selectQuoteService('unsure');
                                onNavigate();
                            }}
                            className="text-ink-soft hover:text-ink"
                        >
                            Not sure? We’ll help you choose
                        </SectionLink>
                    </div>
                </div>

                <div aria-hidden="true" className="relative hidden aspect-[4/3] overflow-hidden rounded-[1.75rem] lg:col-span-5 lg:block">
                    <AnimatePresence initial={false}>
                        <m.div
                            key={current?.slug}
                            initial={{ opacity: 0, scale: 1.04 }}
                            animate={{ opacity: 1, scale: 1 }}
                            exit={{ opacity: 0 }}
                            transition={{ duration: 0.5, ease: EASE_OUT }}
                            className="bg-teal-night absolute inset-0"
                        >
                            {current?.image && <SiteImage image={current.image} decorative sizes="32rem" className="size-full" />}
                            <div className="from-teal-night/85 absolute inset-0 bg-gradient-to-t via-transparent to-transparent" />
                            <p className="absolute inset-x-6 bottom-5 line-clamp-2 text-sm leading-relaxed text-white/90">{current?.summary}</p>
                        </m.div>
                    </AnimatePresence>
                </div>
            </div>
        </m.div>
    );
}

/** The About ▾ dropdown: it sits right after its button, so Tab order is the natural one. */
function AboutPanel({ url, links, onNavigate }: { url: string; links: NavLink[]; onNavigate: () => void }) {
    return (
        <m.div
            id="about-menu"
            initial={{ opacity: 0, y: -6 }}
            animate={{ opacity: 1, y: 0 }}
            exit={{ opacity: 0, y: -6, transition: { duration: 0.15 } }}
            transition={{ duration: 0.25, ease: EASE_OUT }}
            className="absolute top-full left-1/2 w-72 -translate-x-1/2 pt-3"
        >
            <ul className="border-line/80 bg-paper rounded-[1.5rem] border p-2 shadow-[0_30px_60px_-30px_rgba(15,59,53,0.45)]">
                {links.map((link) => {
                    const current = isCurrent(url, link.href);

                    return (
                        <li key={link.href}>
                            <Link
                                href={link.href}
                                onClick={onNavigate}
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    'focus-visible:outline-teal block rounded-2xl px-4 py-3 transition-colors focus-visible:outline-2',
                                    current ? 'bg-mint' : 'hover:bg-linen',
                                )}
                            >
                                <span className="font-display text-ink block text-lg leading-tight">{link.label}</span>
                                <span className="text-ink-soft mt-0.5 block text-sm">{link.description}</span>
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </m.div>
    );
}

export function SiteHeader({ services, quoteHref, contact }: { services: Service[]; quoteHref: string; contact: Contact }) {
    const [scrolled, setScrolled] = useState(false);
    const [open, setOpen] = useState(false);
    const booking = useOnlineBooking();
    const [menu, setMenu] = useState<MenuKey | null>(null);
    const [hovered, setHovered] = useState<string | null>(null);
    const closeTimer = useRef<number>(undefined);
    const buttons = useRef<Partial<Record<MenuKey, HTMLButtonElement | null>>>({});
    // Opened by a mouse hover: the click that usually follows keeps it open instead of toggling it shut.
    const openedByHover = useRef<MenuKey | null>(null);
    const header = useRef<HTMLElement>(null);
    const { scrollY } = useScroll();
    const lenis = useLenis();
    const url = usePage().url;
    const onHome = pathOf(url) === '/';
    const hasServices = services.length > 0;
    const servicesCurrent = isCurrent(url, SERVICES_INDEX.href) || services.some((service) => isCurrent(url, service.path));
    const pricesCurrent = isCurrent(url, PRICES.href);
    const joinCurrent = isCurrent(url, JOIN.href);
    // The business phone (Business details), to tap and call: none when the owner hasn't set one.
    const phone = contact.phone;
    const dial = phone ? `tel:${phone.replace(/\s+/g, '')}` : null;
    const shown = useIsShown();
    const aboutLinks = ABOUT_LINKS.filter((link) => shown(link.href));
    const aboutCurrent = aboutLinks.some((link) => isCurrent(url, link.href));
    // While the quote form is hidden, the main button leads to online booking (or Contact).
    const quoteLabel = quoteHref === '/book' ? 'Get Pricing & Book' : quoteHref === '/contact' ? 'Contact Us' : null;
    // The blog index, a category or an article.
    const blogCurrent = pathOf(url) === BLOG.href || pathOf(url).startsWith(`${BLOG.href}/`);

    useMotionValueEvent(scrollY, 'change', (y) => setScrolled(y > 12));

    useEffect(() => {
        if (!open) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => event.key === 'Escape' && setOpen(false);
        window.addEventListener('keydown', onKeyDown);
        document.body.style.overflow = 'hidden';
        lenis?.stop();

        return () => {
            window.removeEventListener('keydown', onKeyDown);
            document.body.style.overflow = '';
            lenis?.start();
        };
    }, [open, lenis]);

    // A dropdown closes on Escape (focus returns to its button), on a click outside and when focus leaves the header.
    useEffect(() => {
        if (!menu) return;
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') return;
            setMenu(null);
            if (header.current?.contains(document.activeElement)) buttons.current[menu]?.focus();
        };
        const onPointer = (event: PointerEvent) => !header.current?.contains(event.target as Node) && setMenu(null);
        window.addEventListener('keydown', onKeyDown);
        window.addEventListener('pointerdown', onPointer);

        return () => {
            window.removeEventListener('keydown', onKeyDown);
            window.removeEventListener('pointerdown', onPointer);
        };
    }, [menu]);

    useEffect(() => () => window.clearTimeout(closeTimer.current), []);

    const openMenu = (key: MenuKey) => {
        window.clearTimeout(closeTimer.current);
        setMenu(key);
    };
    // A short grace period, so moving the pointer down into a panel doesn't close it.
    const closeMenuSoon = () => {
        window.clearTimeout(closeTimer.current);
        closeTimer.current = window.setTimeout(() => setMenu(null), 160);
    };
    // Hover only for real mice: touch screens fire a fake mouseenter right before the tap.
    const hoverProps = (key: MenuKey) => ({
        onPointerEnter: (event: ReactPointerEvent<HTMLElement>) => {
            if (event.pointerType !== 'mouse') return;
            if (menu !== key) openedByHover.current = key;
            openMenu(key);
        },
        onPointerLeave: (event: ReactPointerEvent<HTMLElement>) => event.pointerType === 'mouse' && closeMenuSoon(),
    });
    const toggleMenu = (key: MenuKey) => {
        if (menu === key && openedByHover.current === key) {
            openedByHover.current = null;

            return;
        }
        openedByHover.current = null;
        setMenu((value) => (value === key ? null : key));
    };
    const onMenuButtonKeyDown = (key: MenuKey) => (event: ReactKeyboardEvent<HTMLButtonElement>) => {
        // A keyboard toggle is never the click that follows a hover.
        if (event.key === 'Enter' || event.key === ' ') openedByHover.current = null;
        // Services: Tab from the open button goes into the panel (it comes later in the DOM), not on along the bar.
        if (key !== 'services' || event.key !== 'Tab' || event.shiftKey || menu !== 'services') return;
        const first = document.querySelector<HTMLElement>('#services-menu a[href]');
        if (!first) return;
        event.preventDefault();
        first.focus();
    };
    const onPanelTabOut = (direction: 'back' | 'forward') => {
        if (direction === 'back') {
            buttons.current.services?.focus();

            return;
        }
        setMenu(null);
        const next = buttons.current.services?.closest('li')?.nextElementSibling?.querySelector<HTMLElement>('a, button');
        (next ?? header.current?.querySelector<HTMLElement>('a[href$="#quote"]'))?.focus();
    };

    const menuButton = (key: MenuKey, label: string, current: boolean) => (
        <button
            type="button"
            aria-expanded={menu === key}
            ref={(element) => {
                buttons.current[key] = element;
            }}
            aria-controls={menu === key ? `${key}-menu` : undefined}
            onClick={() => toggleMenu(key)}
            onKeyDown={onMenuButtonKeyDown(key)}
            onMouseEnter={() => setHovered(key)}
            onFocus={() => setHovered(key)}
            className={cn(navItemClass, 'cursor-pointer', current && 'text-ink')}
        >
            {label}
            <ChevronDown aria-hidden="true" className={cn('size-4 transition-transform duration-300', menu === key && 'rotate-180')} />
        </button>
    );

    // One pill at a time (it glides between items): an open menu's item, otherwise the hovered or focused one.
    const pill = (key: string) =>
        (menu ?? hovered) === key && <m.span layoutId="nav-pill" transition={SPRING} className="bg-ink/[0.06] absolute inset-0 rounded-full" />;

    const compact = scrolled && !open;

    return (
        <header
            ref={header}
            // Focus moving to something outside the header closes the menu (clicks on blank areas have no relatedTarget).
            onBlur={(event) => event.relatedTarget && !event.currentTarget.contains(event.relatedTarget as Node) && setMenu(null)}
            className={cn(
                'sticky top-0 z-50 border-b transition-[background-color,border-color] duration-300',
                scrolled || open || menu ? 'border-line/80 bg-linen/90 backdrop-blur-md' : 'bg-linen border-transparent',
            )}
        >
            {/* Phones: the bar has no room for it, so the number gets a slim strip above (one tap to call). */}
            {phone && dial && (
                <a href={dial} className="bg-teal-deep flex h-8 items-center justify-center gap-2 text-sm font-semibold text-white sm:hidden">
                    <Phone aria-hidden="true" className="size-3.5" />
                    Call us on {phone}
                </a>
            )}
            <m.div
                initial={false}
                animate={{ height: compact ? 68 : 80 }}
                transition={{ duration: 0.4, ease: EASE_OUT }}
                className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-5 sm:px-8"
            >
                <Link
                    href="/"
                    aria-current={onHome ? 'page' : undefined}
                    className="focus-visible:outline-teal shrink-0 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4"
                >
                    <m.span
                        initial={false}
                        animate={{ scale: compact ? 0.92 : 1 }}
                        transition={{ duration: 0.4, ease: EASE_OUT }}
                        className="block origin-left"
                    >
                        <MaidoraLogo />
                    </m.span>
                </Link>

                <nav
                    aria-label="Main"
                    className="hidden lg:block"
                    onMouseLeave={() => setHovered(null)}
                    onBlur={(event) => !event.currentTarget.contains(event.relatedTarget as Node) && setHovered(null)}
                >
                    <ul className="flex items-center gap-1">
                        <li className="relative" {...(hasServices ? hoverProps('services') : {})}>
                            {pill('services')}
                            {hasServices ? (
                                menuButton('services', SERVICES_INDEX.label, servicesCurrent)
                            ) : (
                                <Link
                                    href={SERVICES_INDEX.href}
                                    aria-current={servicesCurrent ? 'page' : undefined}
                                    onMouseEnter={() => setHovered('services')}
                                    onFocus={() => setHovered('services')}
                                    className={cn(navItemClass, servicesCurrent && 'text-ink')}
                                >
                                    {SERVICES_INDEX.label}
                                </Link>
                            )}
                        </li>
                        {shown(PRICES.href) && (
                            <li className="relative">
                                {pill('prices')}
                                <Link
                                    href={PRICES.href}
                                    aria-current={pricesCurrent ? 'page' : undefined}
                                    onMouseEnter={() => setHovered('prices')}
                                    onFocus={() => setHovered('prices')}
                                    className={cn(navItemClass, pricesCurrent && 'text-ink')}
                                >
                                    {PRICES.label}
                                </Link>
                            </li>
                        )}
                        {aboutLinks.length > 0 && (
                            <li
                                className="relative"
                                {...hoverProps('about')}
                                // Tabbing past the last About link closes its menu.
                                onBlur={(event) =>
                                    event.relatedTarget &&
                                    !event.currentTarget.contains(event.relatedTarget as Node) &&
                                    menu === 'about' &&
                                    setMenu(null)
                                }
                            >
                                {pill('about')}
                                {menuButton('about', 'About', aboutCurrent)}
                                <AnimatePresence>
                                    {menu === 'about' && <AboutPanel url={url} links={aboutLinks} onNavigate={() => setMenu(null)} />}
                                </AnimatePresence>
                            </li>
                        )}
                        {shown(JOIN.href) && (
                            <li className="relative">
                                {pill('join')}
                                <Link
                                    href={JOIN.href}
                                    aria-current={joinCurrent ? 'page' : undefined}
                                    onMouseEnter={() => setHovered('join')}
                                    onFocus={() => setHovered('join')}
                                    className={cn(navItemClass, 'whitespace-nowrap', joinCurrent && 'text-ink')}
                                >
                                    {JOIN.label}
                                </Link>
                            </li>
                        )}
                        {shown(BLOG.href) && (
                            <li className="relative">
                                {pill('blog')}
                                <Link
                                    href={BLOG.href}
                                    aria-current={blogCurrent ? 'page' : undefined}
                                    onMouseEnter={() => setHovered('blog')}
                                    onFocus={() => setHovered('blog')}
                                    className={cn(navItemClass, blogCurrent && 'text-ink')}
                                >
                                    {BLOG.label}
                                </Link>
                            </li>
                        )}
                    </ul>
                </nav>

                <div className="flex items-center gap-2">
                    {phone && dial && (
                        <>
                            {/* Wide screens: the number itself. */}
                            <a
                                href={dial}
                                className="text-ink hover:text-teal-deep mr-2 hidden items-center gap-2 text-sm font-semibold whitespace-nowrap transition-colors xl:inline-flex"
                            >
                                <Phone aria-hidden="true" className="text-teal-deep size-4" />
                                {phone}
                            </a>
                            {/* Tablets and small laptops: a round call button, like the menu button. */}
                            <a
                                href={dial}
                                aria-label={`Call us on ${phone}`}
                                title={phone}
                                className="border-ink/15 text-ink hover:border-ink/35 hidden size-11 shrink-0 items-center justify-center rounded-full border transition-colors sm:inline-flex xl:hidden"
                            >
                                <Phone aria-hidden="true" className="size-[1.1rem]" />
                            </a>
                        </>
                    )}
                    {booking.enabled && quoteHref !== '/book' && (
                        <SiteButton href="/book" inertia variant="secondary" arrow={false} className="hidden h-11 px-5 text-sm xl:inline-flex">
                            Book online
                        </SiteButton>
                    )}
                    <SiteButton
                        href={quoteHref}
                        inertia={quoteHref.startsWith('/')}
                        arrow={false}
                        className="h-11 px-5 text-sm"
                        onClick={() => {
                            setOpen(false);
                            setMenu(null);
                        }}
                    >
                        {quoteLabel ?? 'Get a Quote'}
                    </SiteButton>
                    <button
                        type="button"
                        aria-expanded={open}
                        aria-controls="mobile-nav"
                        onClick={() => setOpen((value) => !value)}
                        className="border-ink/15 text-ink hover:border-ink/35 inline-flex size-11 cursor-pointer items-center justify-center rounded-full border transition-colors lg:hidden"
                    >
                        <span className="sr-only">{open ? 'Close menu' : 'Open menu'}</span>
                        <AnimatePresence mode="wait" initial={false}>
                            <m.span
                                key={open ? 'close' : 'open'}
                                initial={{ rotate: -90, opacity: 0 }}
                                animate={{ rotate: 0, opacity: 1 }}
                                exit={{ rotate: 90, opacity: 0 }}
                                transition={{ duration: 0.2 }}
                            >
                                {open ? <X className="size-5" /> : <Menu className="size-5" />}
                            </m.span>
                        </AnimatePresence>
                    </button>
                </div>
            </m.div>

            <AnimatePresence>
                {menu === 'services' && hasServices && (
                    <div className="hidden lg:block" {...hoverProps('services')}>
                        <ServicesPanel services={services} quoteHref={quoteHref} onNavigate={() => setMenu(null)} onTabOut={onPanelTabOut} />
                    </div>
                )}
            </AnimatePresence>

            <AnimatePresence>
                {open && (
                    <m.div
                        id="mobile-nav"
                        initial={{ opacity: 0, y: -12 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: -12 }}
                        transition={{ duration: 0.35, ease: EASE_OUT }}
                        className={cn(
                            'border-line/80 bg-linen overflow-y-auto border-t lg:hidden',
                            // Below the bar (5rem) and, on phones, the call strip (2rem).
                            phone ? 'h-[calc(100dvh-7rem)] sm:h-[calc(100dvh-5rem)]' : 'h-[calc(100dvh-5rem)]',
                        )}
                    >
                        <m.nav
                            aria-label="Mobile"
                            initial="hidden"
                            animate="visible"
                            variants={stagger(0.06, 0.05)}
                            className="px-5 pt-4 pb-10 sm:px-8"
                        >
                            {hasServices && (
                                <>
                                    <m.p variants={fadeUp} className="text-ink-soft pt-2 text-xs font-semibold tracking-[0.18em] uppercase">
                                        Services
                                    </m.p>
                                    <ul className="mt-3 grid gap-2 sm:grid-cols-2">
                                        {services.map((service) => (
                                            <m.li key={service.slug} variants={fadeUp}>
                                                <Link
                                                    href={service.path}
                                                    onClick={() => setOpen(false)}
                                                    aria-current={isCurrent(url, service.path) ? 'page' : undefined}
                                                    className="bg-paper border-line flex items-center gap-4 rounded-2xl border p-2 pr-4"
                                                >
                                                    {service.image ? (
                                                        <SiteImage
                                                            image={service.image}
                                                            decorative
                                                            sizes="4rem"
                                                            className="size-16 shrink-0 rounded-xl"
                                                        />
                                                    ) : (
                                                        <span className="bg-mint size-16 shrink-0 rounded-xl" />
                                                    )}
                                                    <span className="font-display text-ink flex-1 text-xl leading-tight">{service.title}</span>
                                                    <ArrowUpRight aria-hidden="true" className="text-teal-deep size-5 shrink-0" />
                                                </Link>
                                            </m.li>
                                        ))}
                                    </ul>
                                </>
                            )}
                            <ul className="mt-4">
                                {[SERVICES_INDEX, PRICES, ...ABOUT_LINKS, JOIN, BLOG]
                                    .filter((link) => shown(link.href))
                                    .map((link) => (
                                        <m.li key={link.href} variants={fadeUp}>
                                            <Link
                                                href={link.href}
                                                onClick={() => setOpen(false)}
                                                aria-current={(link === BLOG ? blogCurrent : isCurrent(url, link.href)) ? 'page' : undefined}
                                                className="border-line font-display text-ink aria-[current=page]:text-teal-deep flex items-center justify-between border-b py-5 text-3xl"
                                            >
                                                {link.href === SERVICES_INDEX.href && hasServices ? 'All Services' : link.label}
                                                <ArrowUpRight aria-hidden="true" className="text-teal-deep size-5" />
                                            </Link>
                                        </m.li>
                                    ))}
                            </ul>
                            <m.div variants={fadeUp}>
                                <SiteButton
                                    href={quoteHref}
                                    inertia={quoteHref.startsWith('/')}
                                    className="mt-8 w-full"
                                    onClick={() => setOpen(false)}
                                >
                                    {quoteLabel ?? 'Get a Tailored Quote'}
                                </SiteButton>
                                {booking.enabled && quoteHref !== '/book' && (
                                    <SiteButton href="/book" inertia variant="secondary" className="mt-3 w-full" onClick={() => setOpen(false)}>
                                        Book online
                                    </SiteButton>
                                )}
                                {phone && dial && (
                                    <a
                                        href={dial}
                                        className="text-ink hover:text-teal-deep mt-6 hidden items-center justify-center gap-2 font-semibold sm:flex"
                                    >
                                        <Phone aria-hidden="true" className="text-teal-deep size-4" />
                                        Call us on {phone}
                                    </a>
                                )}
                            </m.div>
                        </m.nav>
                    </m.div>
                )}
            </AnimatePresence>
        </header>
    );
}
