import { cn } from '@/lib/utils';
import { type SiteImageData } from '@/types/media';
import { useEffect, useRef, useState, type CSSProperties } from 'react';

export type ImageTone = 'natural' | 'duotone' | 'none';

const TONES: Record<ImageTone, string> = {
    // A soft, warm grade so photos from different sources read as one family.
    natural: 'photo-grade',
    // Teal-night → linen, via the SVG filter `DuotoneFilter` renders once per page.
    duotone: 'photo-duotone',
    none: '',
};

/**
 * `sizes` for a cover crop. A photo wider than its frame is drawn wider than
 * the frame, so each slot length is scaled up to match (a landscape photo in
 * a portrait frame needs roughly twice the pixels). Expects plain lengths in
 * `sizes` (no commas inside a length). `frame` may list one ratio per slot.
 */
function coverSizes(sizes: string, image: SiteImageData, frame?: number | number[]) {
    if (!frame || !image.width || !image.height) return sizes;
    const frames = Array.isArray(frame) ? frame : [frame];
    const aspect = image.width / image.height;

    return sizes
        .split(',')
        .map((entry, index) => {
            const slot = entry.trim();
            const scale = aspect / (frames[index] ?? frames[frames.length - 1]);
            if (scale <= 1.05) return slot;
            const mediaEnd = slot.lastIndexOf(')') + 1;

            return `${slot.slice(0, mediaEnd)} calc(${slot.slice(mediaEnd).trim()} * ${scale.toFixed(2)})`.trim();
        })
        .join(', ');
}

/**
 * Responsive, focal-point aware library image. The wrapper is the "mask":
 * size and round it with `className`. While a lazy photo loads, its small
 * thumbnail shows blurred underneath (then goes away). The hero (`priority`)
 * skips that so nothing competes with the real image. `decorative` hides a
 * background texture from screen readers. `frame` is the mask's width/height
 * ratio, so `sizes` asks for enough pixels once the photo is cropped to it.
 */
export function SiteImage({
    image,
    sizes = '100vw',
    frame,
    priority = false,
    tone = 'natural',
    decorative = false,
    className,
    imgClassName,
    style,
}: {
    image: SiteImageData;
    sizes?: string;
    frame?: number | number[];
    priority?: boolean;
    tone?: ImageTone;
    decorative?: boolean;
    className?: string;
    imgClassName?: string;
    style?: CSSProperties;
}) {
    const position = `${image.focal.x}% ${image.focal.y}%`;
    const photo = useRef<HTMLImageElement>(null);
    const [loaded, setLoaded] = useState(false);

    // A photo that finished loading before hydration never fires onLoad; a swapped one starts over.
    useEffect(() => {
        setLoaded(photo.current?.complete ?? false);
    }, [image.url]);

    return (
        <span className={cn('bg-sand relative block overflow-hidden', className)} style={style} aria-hidden={decorative || undefined}>
            {!priority && !loaded && image.placeholder && (
                <img
                    src={image.placeholder}
                    alt=""
                    aria-hidden="true"
                    loading="lazy"
                    decoding="async"
                    style={{ objectPosition: position }}
                    className="absolute inset-0 size-full scale-110 object-cover blur-xl"
                />
            )}
            <img
                ref={photo}
                onLoad={() => setLoaded(true)}
                src={image.url}
                srcSet={image.srcset ?? undefined}
                sizes={image.srcset ? coverSizes(sizes, image, frame) : undefined}
                width={image.width}
                height={image.height}
                alt={decorative ? '' : image.alt}
                loading={priority ? 'eager' : 'lazy'}
                decoding="async"
                fetchPriority={priority ? 'high' : 'auto'}
                style={{ objectPosition: position }}
                className={cn('relative size-full object-cover', TONES[tone], imgClassName)}
            />
        </span>
    );
}

/** The duotone filter referenced by `tone="duotone"`; rendered once in the site layout. */
export function DuotoneFilter() {
    return (
        <svg aria-hidden="true" width="0" height="0" className="pointer-events-none absolute">
            <filter id="maidora-duotone" colorInterpolationFilters="sRGB">
                <feColorMatrix type="matrix" values="0.3 0.59 0.11 0 0  0.3 0.59 0.11 0 0  0.3 0.59 0.11 0 0  0 0 0 1 0" />
                <feComponentTransfer>
                    {/* teal-night #0F3B35 → linen #F6F3EC */}
                    <feFuncR type="table" tableValues="0.059 0.965" />
                    <feFuncG type="table" tableValues="0.231 0.953" />
                    <feFuncB type="table" tableValues="0.208 0.925" />
                </feComponentTransfer>
            </filter>
        </svg>
    );
}
