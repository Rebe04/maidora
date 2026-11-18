import { useQuoteHref } from '@/components/site/use-site-navigation';
import { cn } from '@/lib/utils';
import { type ServiceAreaOption } from '@/types/site';
import { MapPin, Search } from 'lucide-react';
import { AnimatePresence, m, useReducedMotion } from 'motion/react';
import { useEffect, useId, useMemo, useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import { EASE_OUT, SPRING } from './motion';
import { focusQuoteSuburb } from './quote-events';
import { SiteButton, Sparkle } from './ui';

type Result = { found: true; area: ServiceAreaOption } | { found: false; query: string } | null;

const normalise = (value: string) => value.trim().toLowerCase();

/** Eight sparkles fly out from the tick when a suburb is found. */
function SparkleBurst() {
    return (
        <span aria-hidden="true" className="pointer-events-none absolute inset-0">
            {Array.from({ length: 8 }, (_, index) => {
                const angle = (index / 8) * Math.PI * 2;

                return (
                    <m.span
                        key={index}
                        initial={{ x: 0, y: 0, scale: 0, opacity: 1 }}
                        animate={{ x: Math.cos(angle) * 34, y: Math.sin(angle) * 34, scale: [0, 1, 0.4], opacity: [1, 1, 0] }}
                        transition={{ duration: 0.8, ease: EASE_OUT, delay: 0.1 }}
                        className="text-teal absolute top-1/2 left-1/2 -mt-1.5 -ml-1.5"
                    >
                        <Sparkle className="size-3" />
                    </m.span>
                );
            })}
        </span>
    );
}

/**
 * E9: type a suburb (or postcode) and find out straight away whether Maidora
 * cleans there. An accessible combobox: arrows move through suggestions,
 * Enter picks one, Escape closes the list.
 */
export function SuburbChecker({
    areas,
    cta,
    onResult,
}: {
    areas: ServiceAreaOption[];
    cta: string;
    onResult: (area: ServiceAreaOption | null) => void;
}) {
    const quoteHref = useQuoteHref();
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [highlighted, setHighlighted] = useState(0);
    const [result, setResult] = useState<Result>(null);
    const reduceMotion = useReducedMotion();
    const blurTimer = useRef<number>(undefined);
    useEffect(() => () => window.clearTimeout(blurTimer.current), []);
    const id = useId();
    const listId = `${id}-list`;

    const suggestions = useMemo(() => {
        const term = normalise(query);
        if (term.length < 2) return [];

        return areas
            .filter((area) => normalise(area.suburb).includes(term) || area.postcode.startsWith(term))
            .sort((a, b) => Number(!normalise(a.suburb).startsWith(term)) - Number(!normalise(b.suburb).startsWith(term)))
            .slice(0, 6);
    }, [areas, query]);

    const choose = (area: ServiceAreaOption) => {
        setQuery(area.suburb);
        setOpen(false);
        setResult({ found: true, area });
        onResult(area);
    };

    const check = (event?: FormEvent) => {
        event?.preventDefault();
        const term = normalise(query);
        if (term === '') return;
        const exact = areas.find((area) => normalise(area.suburb) === term || area.postcode === term);

        if (open && suggestions[highlighted]) choose(suggestions[highlighted]);
        else if (exact) choose(exact);
        else if (suggestions.length === 1) choose(suggestions[0]);
        else {
            setOpen(false);
            setResult({ found: false, query: query.trim() });
            onResult(null);
        }
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        const arrow = event.key === 'ArrowDown' || event.key === 'ArrowUp';
        if (arrow && suggestions.length > 0 && !open) {
            // The first arrow just reopens the list on its current highlight.
            event.preventDefault();
            setOpen(true);
        } else if (event.key === 'ArrowDown' && suggestions.length > 0) {
            event.preventDefault();
            setHighlighted((index) => (index + 1) % suggestions.length);
        } else if (event.key === 'ArrowUp' && suggestions.length > 0) {
            event.preventDefault();
            setHighlighted((index) => (index - 1 + suggestions.length) % suggestions.length);
        } else if (event.key === 'Escape') {
            setOpen(false);
        }
    };

    const expanded = open && suggestions.length > 0;

    return (
        <div className="mt-8">
            <form onSubmit={check} role="search" className="relative">
                <label htmlFor={`${id}-input`} className="text-ink text-sm font-semibold">
                    Check your suburb
                </label>
                {/* Stacked on narrow phones so the field keeps room for its placeholder. */}
                <div className="mt-2 flex flex-col gap-2 min-[26rem]:flex-row">
                    <div className="relative flex-1">
                        <Search aria-hidden="true" className="text-ink-soft pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2" />
                        <input
                            id={`${id}-input`}
                            type="text"
                            role="combobox"
                            autoComplete="off"
                            aria-expanded={expanded}
                            aria-controls={listId}
                            aria-autocomplete="list"
                            aria-activedescendant={expanded ? `${id}-option-${highlighted}` : undefined}
                            placeholder="e.g. Norwood or 5067"
                            value={query}
                            onChange={(event) => {
                                window.clearTimeout(blurTimer.current);
                                setQuery(event.target.value);
                                setHighlighted(0);
                                setOpen(true);
                                if (result) {
                                    setResult(null);
                                    onResult(null);
                                }
                            }}
                            onKeyDown={onKeyDown}
                            onFocus={() => window.clearTimeout(blurTimer.current)}
                            onBlur={() => {
                                blurTimer.current = window.setTimeout(() => setOpen(false), 120);
                            }}
                            className="border-line bg-paper text-ink placeholder:text-ink-soft/70 focus:border-teal focus:ring-teal/20 h-12 w-full rounded-full border pr-4 pl-11 text-[0.95rem] outline-none focus:ring-4"
                        />
                        <ul
                            id={listId}
                            role="listbox"
                            aria-label="Suburbs we clean"
                            className={cn(
                                'border-line bg-paper absolute inset-x-0 top-full z-20 mt-2 overflow-hidden rounded-2xl border py-1 shadow-[0_24px_50px_-28px_rgba(15,59,53,0.5)]',
                                !expanded && 'hidden',
                            )}
                        >
                            {suggestions.map((area, index) => (
                                <li
                                    key={`${area.suburb}-${area.postcode}`}
                                    id={`${id}-option-${index}`}
                                    role="option"
                                    aria-selected={index === highlighted}
                                    onMouseDown={(event) => event.preventDefault()}
                                    onClick={() => choose(area)}
                                    onMouseEnter={() => setHighlighted(index)}
                                    className={cn(
                                        'flex cursor-pointer items-center justify-between px-4 py-2.5 text-sm',
                                        index === highlighted ? 'bg-mint text-teal-deep' : 'text-ink',
                                    )}
                                >
                                    <span className="font-medium">{area.suburb}</span>
                                    <span className="text-ink-soft text-xs">{area.postcode}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <button
                        type="submit"
                        className="btn-shine bg-teal-deep hover:bg-teal-night focus-visible:outline-teal h-12 shrink-0 cursor-pointer rounded-full px-5 text-sm font-semibold text-white transition-colors focus-visible:outline-2 focus-visible:outline-offset-2"
                    >
                        {cta}
                    </button>
                </div>
            </form>

            <div aria-live="polite">
                <AnimatePresence mode="wait" initial={false}>
                    {result && (
                        <m.div
                            key={result.found ? `yes-${result.area.suburb}` : `no-${result.query}`}
                            initial={{ opacity: 0, y: 10 }}
                            animate={{ opacity: 1, y: 0 }}
                            exit={{ opacity: 0, y: -6 }}
                            transition={{ duration: 0.4, ease: EASE_OUT }}
                            className={cn(
                                'mt-4 flex flex-col gap-4 rounded-2xl px-5 py-4 sm:flex-row sm:items-center sm:justify-between',
                                result.found ? 'bg-mint' : 'bg-sand',
                            )}
                        >
                            <div className="flex items-center gap-4">
                                <span className="relative flex size-10 shrink-0 items-center justify-center">
                                    {result.found ? (
                                        <>
                                            <m.span
                                                initial={{ scale: 0 }}
                                                animate={{ scale: 1 }}
                                                transition={SPRING}
                                                className="bg-teal-deep flex size-10 items-center justify-center rounded-full text-white"
                                            >
                                                <svg viewBox="0 0 16 16" fill="none" className="size-4" aria-hidden="true">
                                                    <m.path
                                                        d="M3.5 8.5l3 3 6-7"
                                                        stroke="currentColor"
                                                        strokeWidth="2"
                                                        strokeLinecap="round"
                                                        strokeLinejoin="round"
                                                        initial={{ pathLength: 0 }}
                                                        animate={{ pathLength: 1 }}
                                                        transition={{ duration: 0.35, delay: 0.15 }}
                                                    />
                                                </svg>
                                            </m.span>
                                            {!reduceMotion && <SparkleBurst />}
                                        </>
                                    ) : (
                                        <span className="bg-paper text-teal-deep flex size-10 items-center justify-center rounded-full">
                                            <MapPin aria-hidden="true" className="size-4" />
                                        </span>
                                    )}
                                </span>
                                <p className="text-ink leading-snug">
                                    {result.found ? (
                                        <>
                                            <strong className="font-semibold">We clean in {result.area.suburb}.</strong>{' '}
                                            <span className="text-ink-soft">Let’s get your quote started.</span>
                                        </>
                                    ) : (
                                        <>
                                            <strong className="font-semibold">{result.query} isn’t on our list yet.</strong>{' '}
                                            <span className="text-ink-soft">Ask in your quote request and we’ll confirm.</span>
                                        </>
                                    )}
                                </p>
                            </div>
                            <SiteButton
                                href={quoteHref}
                                inertia={quoteHref.startsWith('/')}
                                variant={result.found ? 'primary' : 'secondary'}
                                className="h-11 shrink-0 self-start px-5 text-sm sm:self-auto"
                                onClick={() => focusQuoteSuburb(result.found ? result.area.suburb : result.query)}
                            >
                                {result.found ? 'Get my quote' : 'Ask in my quote'}
                            </SiteButton>
                        </m.div>
                    )}
                </AnimatePresence>
            </div>
        </div>
    );
}
