import { type SiteImageData } from '@/types/media';
import { MoveHorizontal } from 'lucide-react';
import { useState } from 'react';
import { Reveal } from '../motion';
import { SiteImage } from '../site-image';
import { Eyebrow, SectionTitle } from '../ui';

// The frame is 16:9 from `sm` up and 4:3 on phones.
const SIZES = '(min-width: 1280px) 80rem, (min-width: 640px) 100vw, 100vw';
const FRAMES = [16 / 9, 16 / 9, 4 / 3];

/**
 * E11: drag (or use the arrow keys) to wipe between the before and after
 * photos. A native range input does the work, so mouse, touch, keyboard and
 * screen readers all get the same control; the visuals follow its value.
 */
export function BeforeAfter({ before, after, serviceTitle }: { before: SiteImageData; after: SiteImageData; serviceTitle: string }) {
    const [position, setPosition] = useState(50);

    return (
        <section className="mx-auto max-w-7xl px-5 py-24 sm:px-8 lg:py-28">
            <Reveal className="max-w-2xl">
                <Eyebrow>Before & after</Eyebrow>
                <SectionTitle>See the Difference</SectionTitle>
                <p className="text-ink-soft mt-5 text-lg leading-relaxed">
                    A real {serviceTitle.toLowerCase()} by Maidora. Drag the handle to compare.
                </p>
            </Reveal>

            <Reveal delay={0.1} className="relative mt-12 aspect-[4/3] overflow-hidden rounded-[2rem] select-none sm:aspect-[16/9]">
                <SiteImage image={after} sizes={SIZES} frame={FRAMES} className="absolute inset-0 size-full" />
                <div className="absolute inset-0" style={{ clipPath: `inset(0 ${100 - position}% 0 0)` }}>
                    <SiteImage image={before} sizes={SIZES} frame={FRAMES} className="size-full" />
                </div>

                <span className="bg-ink/70 absolute top-5 left-5 rounded-full px-3 py-1 text-xs font-semibold tracking-[0.14em] text-white uppercase backdrop-blur-sm">
                    Before
                </span>
                <span className="bg-teal-deep/90 absolute top-5 right-5 rounded-full px-3 py-1 text-xs font-semibold tracking-[0.14em] text-white uppercase backdrop-blur-sm">
                    After
                </span>

                {/* The divider and knob mirror the range input underneath. */}
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-y-0 w-0.5 -translate-x-1/2 bg-white"
                    style={{ left: `${position}%` }}
                >
                    <span className="text-teal-deep absolute top-1/2 left-1/2 flex size-12 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-white shadow-[0_10px_30px_-10px_rgba(6,40,35,0.6)]">
                        <MoveHorizontal className="size-5" />
                    </span>
                </div>

                <input
                    type="range"
                    min={0}
                    max={100}
                    value={position}
                    onChange={(event) => setPosition(Number(event.target.value))}
                    aria-label="Compare the before and after photos"
                    aria-valuetext={`${position}% before photo`}
                    className="peer absolute inset-0 size-full cursor-ew-resize opacity-0"
                />
                <span
                    aria-hidden="true"
                    className="peer-focus-visible:ring-teal pointer-events-none absolute inset-0 rounded-[2rem] peer-focus-visible:ring-4 peer-focus-visible:ring-inset"
                />
            </Reveal>
        </section>
    );
}
