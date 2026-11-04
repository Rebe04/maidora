import { type HomeContent } from '@/types/content';
import { Sparkle } from '../ui';

function TickerRow({ items, hidden = false }: { items: string[]; hidden?: boolean }) {
    return (
        <ul aria-hidden={hidden || undefined} className="flex shrink-0 items-center">
            {items.map((item, index) => (
                <li key={index} className="font-display flex items-center gap-10 pr-10 text-2xl whitespace-nowrap italic sm:text-[1.9rem]">
                    {item}
                    <Sparkle className="text-teal size-4" />
                </li>
            ))}
        </ul>
    );
}

export function ServiceTicker({ content }: { content: HomeContent['ticker'] }) {
    if (!content.visible || content.items.length === 0) return null;

    return (
        <div className="bg-ink text-linen overflow-hidden py-5">
            <div className="marquee-track flex w-max">
                <TickerRow items={content.items} />
                <TickerRow items={content.items} hidden />
            </div>
        </div>
    );
}
