import { cn } from '@/lib/utils';
import { type SiteImageData } from '@/types/media';
import { Pause, Play } from 'lucide-react';
import { useState } from 'react';
import { SiteImage } from './site-image';

/** Enough photos per copy that one copy is always wider than the screen (no gap in the loop). */
const MIN_PER_COPY = 8;

/**
 * E18: a slow, endless row of photos. It pauses under the pointer, and a
 * button stops it for touch and keyboard users (WCAG 2.2.2). The list is drawn
 * twice so the loop never jumps (the copy is hidden from assistive
 * technology). With reduced motion it stands still and scrolls sideways.
 */
export function PhotoMarquee({ photos, label }: { photos: SiteImageData[]; label: string }) {
    const [paused, setPaused] = useState(false);
    if (photos.length === 0) return null;

    const repeat = Math.ceil(MIN_PER_COPY / photos.length);
    const row = Array.from({ length: repeat }, () => photos).flat();

    return (
        <div>
            {/* Focusable so the still, sideways-scrolling version (reduced motion) can be scrolled with the keyboard. */}
            <div
                role="region"
                aria-label={label}
                tabIndex={0}
                className="focus-visible:ring-teal relative overflow-hidden focus-visible:ring-2 focus-visible:outline-none motion-reduce:overflow-x-auto"
            >
                {/* Each copy carries its own trailing gap, so -50% lands exactly on the second copy. */}
                <div className={cn('marquee-track flex w-max py-2', paused && '[animation-play-state:paused]')}>
                    {[0, 1].map((copy) => (
                        <ul
                            key={copy}
                            role="list"
                            aria-hidden={copy === 1 || undefined}
                            className={copy === 1 ? 'flex gap-4 pr-4 motion-reduce:hidden' : 'flex gap-4 pr-4'}
                        >
                            {row.map((photo, index) => (
                                <li
                                    key={`${photo.id}-${index}`}
                                    className="h-72 w-56 shrink-0 overflow-hidden rounded-[1.75rem] even:mt-10 sm:h-80 sm:w-64"
                                >
                                    {/* Repeats beyond the first set are visual filler. */}
                                    <SiteImage
                                        image={photo}
                                        decorative={copy === 1 || index >= photos.length}
                                        sizes="16rem"
                                        frame={0.8}
                                        className="size-full"
                                    />
                                </li>
                            ))}
                        </ul>
                    ))}
                </div>
            </div>
            <div className="mx-auto mt-4 flex max-w-7xl justify-end px-5 motion-reduce:hidden sm:px-8">
                <button
                    type="button"
                    onClick={() => setPaused((value) => !value)}
                    aria-pressed={paused}
                    className="text-ink-soft hover:text-teal-deep focus-visible:ring-teal inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-medium focus-visible:ring-2 focus-visible:outline-none"
                >
                    {paused ? <Play aria-hidden="true" className="size-4" /> : <Pause aria-hidden="true" className="size-4" />}
                    {paused ? 'Play photos' : 'Pause photos'}
                </button>
            </div>
        </div>
    );
}
