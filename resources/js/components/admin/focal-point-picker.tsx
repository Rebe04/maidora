import { Sparkle } from '@/components/site/ui';
import { type KeyboardEvent, type PointerEvent, useRef } from 'react';

type Point = { x: number; y: number };

const clamp = (value: number) => Math.min(100, Math.max(0, Math.round(value)));

/**
 * Click or drag on the photo to choose the part that must stay visible when it
 * is cropped (object-position). Arrow keys nudge by 1% (5% with Shift).
 */
export function FocalPointPicker({ src, value, onChange }: { src: string; value: Point; onChange: (point: Point) => void }) {
    const frame = useRef<HTMLDivElement>(null);

    const pick = (event: PointerEvent<HTMLDivElement>) => {
        const rect = frame.current?.getBoundingClientRect();
        if (!rect) return;
        onChange({ x: clamp(((event.clientX - rect.left) / rect.width) * 100), y: clamp(((event.clientY - rect.top) / rect.height) * 100) });
    };

    const nudge = (event: KeyboardEvent<HTMLDivElement>) => {
        const step = event.shiftKey ? 5 : 1;
        const moves: Record<string, Point> = {
            ArrowLeft: { x: -step, y: 0 },
            ArrowRight: { x: step, y: 0 },
            ArrowUp: { x: 0, y: -step },
            ArrowDown: { x: 0, y: step },
        };
        const move = moves[event.key];
        if (!move) return;
        event.preventDefault();
        onChange({ x: clamp(value.x + move.x), y: clamp(value.y + move.y) });
    };

    const position = `${value.x}% ${value.y}%`;

    return (
        <div>
            <div
                ref={frame}
                role="slider"
                tabIndex={0}
                aria-label="Focal point (arrow keys move it)"
                aria-valuetext={`${value.x}% from left, ${value.y}% from top`}
                aria-valuenow={value.x}
                aria-valuemin={0}
                aria-valuemax={100}
                onPointerDown={(event) => {
                    event.currentTarget.setPointerCapture(event.pointerId);
                    pick(event);
                }}
                onPointerMove={(event) => event.buttons === 1 && pick(event)}
                onKeyDown={nudge}
                className="focus-visible:ring-teal relative cursor-crosshair touch-none overflow-hidden rounded-xl select-none focus-visible:ring-2 focus-visible:outline-none"
            >
                <img src={src} alt="" draggable={false} className="block w-full" />
                <span
                    aria-hidden="true"
                    style={{ left: `${value.x}%`, top: `${value.y}%` }}
                    className="border-teal-deep text-teal-deep absolute flex size-9 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border-2 bg-white/85 shadow-lg"
                >
                    <Sparkle className="size-3.5" />
                </span>
            </div>
            <p className="text-ink-soft mt-2 text-xs">Click the part of the photo that must always stay visible.</p>
            <div className="mt-3 grid grid-cols-3 gap-2" aria-hidden="true">
                {[
                    ['Square', 'aspect-square'],
                    ['4:3', 'aspect-[4/3]'],
                    ['Wide', 'aspect-[16/9]'],
                ].map(([label, ratio]) => (
                    <figure key={label}>
                        <img src={src} alt="" style={{ objectPosition: position }} className={`${ratio} w-full rounded-lg object-cover`} />
                        <figcaption className="text-ink-soft mt-1 text-center text-[0.7rem]">{label}</figcaption>
                    </figure>
                ))}
            </div>
        </div>
    );
}
