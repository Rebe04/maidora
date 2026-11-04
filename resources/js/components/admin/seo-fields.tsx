import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Field } from './form-section';

const truncate = (text: string, max: number) => (text.length > max ? `${text.slice(0, max - 1).trimEnd()}…` : text);

/** Search title + description with counters and a Google result preview. Empty fields fall back to defaults. */
export function SeoFields({
    path,
    title,
    description,
    fallbackTitle,
    fallbackDescription,
    onChange,
    errors = {},
}: {
    path: string;
    title: string;
    description: string;
    fallbackTitle: string;
    fallbackDescription: string;
    onChange: (field: 'seo_title' | 'meta_description', value: string) => void;
    errors?: { seo_title?: string; meta_description?: string };
}) {
    const shownTitle = title || fallbackTitle;
    const shownDescription = description || fallbackDescription;

    return (
        <div className="space-y-5">
            <Field id="seo_title" label="Search title" error={errors.seo_title} counter={{ value: title, max: 60 }}>
                <Input id="seo_title" value={title} placeholder={fallbackTitle} onChange={(event) => onChange('seo_title', event.target.value)} />
            </Field>
            <Field id="meta_description" label="Search description" error={errors.meta_description} counter={{ value: description, max: 155 }}>
                <Textarea
                    id="meta_description"
                    value={description}
                    placeholder={fallbackDescription}
                    rows={3}
                    onChange={(event) => onChange('meta_description', event.target.value)}
                />
            </Field>
            <div className="border-line bg-paper rounded-xl border p-4" aria-label="Google preview">
                <p className="text-ink-soft truncate text-xs">maidora.com.au{path === '/' ? '' : ` › ${path.replace(/^\//, '')}`}</p>
                {/* Google's link blue: the one colour outside the brand tokens, because this imitates Google. */}
                <p className="mt-1 truncate text-lg leading-snug text-[#1a0dab]">{truncate(shownTitle, 60)}</p>
                <p className="text-ink-soft mt-1 line-clamp-2 text-sm leading-relaxed">{truncate(shownDescription, 155)}</p>
            </div>
            <p className="text-ink-soft text-xs">Leave empty to use the default.</p>
        </div>
    );
}
