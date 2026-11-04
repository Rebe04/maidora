import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { imageFor, type ContentImages, type ImageId, type RichTextDoc } from '@/types/content';
import { type SiteImageData } from '@/types/media';
import { lazy, Suspense } from 'react';
import { Field } from './form-section';
import { ImageField } from './image-field';
import { ListField } from './list-field';
import { type FieldDef, type ItemFieldDef, type PageSectionConfig } from './page-fields/types';
import { RepeaterField } from './repeater-field';

// Tiptap is heavy and only Privacy (later the blog) uses it: load it on demand.
const RichTextField = lazy(() => import('./rich-text-field'));

type SectionValue = Record<string, unknown>;
type Item = Record<string, unknown>;

interface ImageProps {
    /** Resolves the asset ids stored in the content. */
    images: ContentImages;
    /** Called with a freshly picked image, so the editor (and preview) can show it. */
    onImagePicked: (image: SiteImageData) => void;
}

/** A single text, textarea, select or image field. */
function SimpleField({
    field,
    id,
    value,
    onChange,
    error,
    images,
    onImagePicked,
}: ImageProps & { field: ItemFieldDef; id: string; value: unknown; onChange: (value: unknown) => void; error?: string }) {
    if (field.type === 'image') {
        return (
            <Field id={id} label={field.label} hint={field.hint} error={error} wide>
                <ImageField
                    value={imageFor(images, (value as ImageId) ?? null)}
                    onChange={(image) => {
                        if (image) onImagePicked(image);
                        onChange(image?.id ?? null);
                    }}
                />
            </Field>
        );
    }

    if (field.type === 'select') {
        return (
            <Field id={id} label={field.label} hint={field.hint} error={error}>
                <select
                    id={id}
                    value={(value as string) ?? ''}
                    onChange={(event) => onChange(event.target.value)}
                    className="border-input bg-paper focus-visible:ring-ring h-9 w-full rounded-md border px-3 text-sm focus-visible:ring-2 focus-visible:outline-none"
                >
                    {field.options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
            </Field>
        );
    }

    const text = (value as string) ?? '';

    return (
        <Field id={id} label={field.label} hint={field.hint} error={error} counter={{ value: text, max: field.max }} wide>
            {field.type === 'textarea' ? (
                <Textarea id={id} rows={3} value={text} onChange={(event) => onChange(event.target.value)} />
            ) : (
                <Input id={id} value={text} onChange={(event) => onChange(event.target.value)} />
            )}
        </Field>
    );
}

const emptyValue = (field: ItemFieldDef) => (field.type === 'image' ? null : field.type === 'select' ? field.options[0].value : '');

/** Renders one home section's fields from its config; errors are keyed `content.{section}.{field}[.{i}[.{key}]]`. */
export function SectionForm({
    section,
    value,
    onChange,
    errors,
    images,
    onImagePicked,
}: ImageProps & {
    section: PageSectionConfig;
    value: SectionValue;
    onChange: (next: SectionValue) => void;
    errors: Record<string, string | undefined>;
}) {
    const prefix = `content.${section.key}`;
    const set = (key: string, next: unknown) => onChange({ ...value, [key]: next });

    const render = (field: FieldDef) => {
        const id = `${section.key}-${field.key}`;
        const errorKey = `${prefix}.${field.key}`;

        if (field.type === 'list') {
            return (
                <Field key={field.key} id={id} label={field.label} hint={field.hint} wide>
                    <ListField
                        id={id}
                        value={(value[field.key] as string[]) ?? []}
                        onChange={(next) => set(field.key, next)}
                        max={field.max}
                        itemMax={field.itemMax}
                        addLabel={field.addLabel}
                        errors={errors}
                        errorKey={errorKey}
                    />
                </Field>
            );
        }

        if (field.type === 'richtext') {
            return (
                <Field key={field.key} id={id} label={field.label} hint={field.hint} error={errors[errorKey]} wide>
                    <Suspense fallback={<div className="border-input bg-paper min-h-60 animate-pulse rounded-md border" />}>
                        <RichTextField
                            id={id}
                            label={field.label}
                            value={value[field.key] as RichTextDoc}
                            onChange={(next) => set(field.key, next)}
                            max={field.max}
                            invalid={Boolean(errors[errorKey])}
                        />
                    </Suspense>
                </Field>
            );
        }

        if (field.type === 'repeater') {
            const items = (value[field.key] as Item[]) ?? [];

            return (
                <Field key={field.key} id={id} label={field.label} wide>
                    <RepeaterField<Item>
                        value={items}
                        onChange={(next) => set(field.key, next)}
                        max={field.max}
                        addLabel={field.addLabel}
                        itemLabel={field.label.replace(/s$/, '')}
                        error={errors[errorKey]}
                        newItem={() => Object.fromEntries(field.itemFields.map((itemField) => [itemField.key, emptyValue(itemField)]))}
                        renderItem={(item, update, index) =>
                            field.itemFields.map((itemField) => (
                                <SimpleField
                                    key={itemField.key}
                                    field={itemField}
                                    id={`${id}-${index}-${itemField.key}`}
                                    value={item[itemField.key]}
                                    onChange={(next) => update({ ...item, [itemField.key]: next })}
                                    error={errors[`${errorKey}.${index}.${itemField.key}`]}
                                    images={images}
                                    onImagePicked={onImagePicked}
                                />
                            ))
                        }
                    />
                </Field>
            );
        }

        return (
            <SimpleField
                key={field.key}
                field={field}
                id={id}
                value={value[field.key]}
                onChange={(next) => set(field.key, next)}
                error={errors[errorKey]}
                images={images}
                onImagePicked={onImagePicked}
            />
        );
    };

    return <div className="grid gap-5 sm:grid-cols-2">{section.fields.map(render)}</div>;
}
