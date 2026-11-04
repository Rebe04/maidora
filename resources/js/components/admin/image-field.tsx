import { Button } from '@/components/ui/button';
import { type SiteImageData } from '@/types/media';
import { ImagePlus } from 'lucide-react';
import { useState } from 'react';
import { MediaPicker } from './media-picker';

/** A single image slot backed by the media library. */
export function ImageField({ value, onChange }: { value: SiteImageData | null; onChange: (image: SiteImageData | null) => void }) {
    const [open, setOpen] = useState(false);

    return (
        <div>
            {value ? (
                <div className="flex flex-wrap items-end gap-4">
                    <img
                        src={value.url}
                        alt={value.alt}
                        style={{ objectPosition: `${value.focal.x}% ${value.focal.y}%` }}
                        className="border-line aspect-[4/3] w-48 rounded-xl border object-cover"
                    />
                    <div className="flex gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => setOpen(true)}>
                            Change
                        </Button>
                        <Button type="button" variant="ghost" size="sm" onClick={() => onChange(null)}>
                            Remove
                        </Button>
                    </div>
                </div>
            ) : (
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="border-line text-ink-soft hover:border-teal/60 hover:text-teal-deep flex aspect-[4/3] w-48 flex-col items-center justify-center gap-2 rounded-xl border border-dashed text-sm transition-colors"
                >
                    <ImagePlus className="size-5" />
                    Choose image
                </button>
            )}
            <MediaPicker open={open} onOpenChange={setOpen} onSelect={(asset) => onChange(asset)} />
        </div>
    );
}
