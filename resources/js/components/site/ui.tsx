import { cn } from '@/lib/utils';
import { Link, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { type ComponentProps, type MouseEventHandler, type ReactNode } from 'react';
import { pathOf } from './site-nav';

/** The four-point sparkle from the Maidora logo, used as the site's recurring motif. */
export function Sparkle({ className, ...props }: ComponentProps<'svg'>) {
    return (
        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" className={cn('size-4', className)} {...props}>
            <path d="M12 0C12.9 6.6 17.4 11.1 24 12C17.4 12.9 12.9 17.4 12 24C11.1 17.4 6.6 12.9 0 12C6.6 11.1 11.1 6.6 12 0Z" />
        </svg>
    );
}

export function MaidoraLogo({ tone = 'brand', className }: { tone?: 'brand' | 'light'; className?: string }) {
    return (
        <span
            role="img"
            aria-label="Maidora Cleaning Services Adelaide logo"
            className={cn('inline-flex flex-col items-center leading-none', tone === 'light' ? 'text-white' : 'text-teal-deep', className)}
        >
            <Sparkle className="mb-1 size-2.5 sm:size-3" />
            <span className="font-display pl-[0.16em] text-[1.3rem] font-medium tracking-[0.16em] sm:text-[1.5rem]">MAIDORA</span>
            <span className="mt-1 pl-[0.45em] text-[0.45rem] font-semibold tracking-[0.45em] sm:text-[0.5rem]">CLEANING SERVICES</span>
        </span>
    );
}

export function Eyebrow({ children, tone = 'brand', className }: { children: ReactNode; tone?: 'brand' | 'light'; className?: string }) {
    return (
        <p
            className={cn(
                'inline-flex items-center gap-2 text-[0.78rem] font-semibold tracking-[0.18em] uppercase',
                tone === 'light' ? 'text-mint' : 'text-teal-deep',
                className,
            )}
        >
            <Sparkle className="size-3" />
            {children}
        </p>
    );
}

export function SectionTitle({ children, className }: { children: ReactNode; className?: string }) {
    return (
        <h2 className={cn('font-display mt-5 text-[clamp(2.1rem,4.2vw,3.5rem)] leading-[1.05] tracking-[-0.015em] text-balance', className)}>
            {children}
        </h2>
    );
}

const buttonVariants = {
    primary: 'btn-shine bg-teal-deep text-white hover:bg-teal-night',
    secondary: 'border border-ink/15 text-ink hover:border-ink/35 hover:bg-paper',
    light: 'btn-shine bg-paper text-ink hover:bg-white',
    'outline-light': 'border border-white/40 text-white hover:border-white hover:bg-white/10',
} as const;

interface SiteButtonProps {
    href: string;
    children: ReactNode;
    variant?: keyof typeof buttonVariants;
    /** Use an Inertia visit instead of a plain anchor (for links to other pages). */
    inertia?: boolean;
    arrow?: boolean;
    className?: string;
    onClick?: MouseEventHandler<Element>;
}

export function SiteButton({ href, children, variant = 'primary', inertia = false, arrow = true, className, onClick }: SiteButtonProps) {
    const classes = cn(
        'group inline-flex h-12 cursor-pointer items-center justify-center gap-2 rounded-full px-6 text-[0.95rem] font-semibold whitespace-nowrap transition-colors duration-200',
        'focus-visible:outline-teal focus-visible:outline-2 focus-visible:outline-offset-2',
        buttonVariants[variant],
        className,
    );

    const content = (
        <>
            {children}
            {arrow && <ArrowRight aria-hidden="true" className="size-4 transition-transform duration-200 group-hover:translate-x-0.5" />}
        </>
    );

    if (inertia) {
        return (
            <Link href={href} className={classes} onClick={onClick}>
                {content}
            </Link>
        );
    }

    return (
        <a href={href} className={classes} onClick={onClick}>
            {content}
        </a>
    );
}

/**
 * A link to a page section (`#quote`, `/#faqs`…). On the section's own page it is a
 * plain anchor, so the browser and Lenis glide there; from another page it is an
 * Inertia visit, so the site doesn't reload.
 */
export function SectionLink({
    href,
    className,
    onClick,
    children,
}: {
    href: string;
    className?: string;
    onClick?: MouseEventHandler<Element>;
    children: ReactNode;
}) {
    const { url } = usePage();
    const otherPage = href.startsWith('/') && pathOf(href) !== pathOf(url);

    if (otherPage) {
        return (
            <Link href={href} className={className} onClick={onClick}>
                {children}
            </Link>
        );
    }

    return (
        <a href={href} className={className} onClick={onClick}>
            {children}
        </a>
    );
}
