/**
 * Field config shared by every page editor. Each page's sections mirror its
 * `App\Content\…Page::rules()`: keep keys and maximum lengths in sync (PHP is
 * the source of truth).
 */
export type TextField = { key: string; label: string; type: 'text' | 'textarea'; max: number; hint?: string };
/** A media-library image; the content stores its asset id. */
export type ImageFieldDef = { key: string; label: string; type: 'image'; hint?: string };
export type SelectFieldDef = { key: string; label: string; type: 'select'; options: readonly { value: string; label: string }[]; hint?: string };
export type ItemFieldDef = TextField | ImageFieldDef | SelectFieldDef;
export type ListFieldDef = { key: string; label: string; type: 'list'; max: number; itemMax: number; addLabel: string; hint?: string };
export type RepeaterFieldDef = { key: string; label: string; type: 'repeater'; max: number; addLabel: string; itemFields: ItemFieldDef[] };
/** Long-form formatted text (headings, lists, links); `max` counts characters of text. */
export type RichTextFieldDef = { key: string; label: string; type: 'richtext'; max: number; hint?: string };
export type FieldDef = ItemFieldDef | ListFieldDef | RepeaterFieldDef | RichTextFieldDef;

export interface PageSectionConfig {
    key: string;
    label: string;
    description: string;
    /** Element id on the public page, used to scroll the preview. */
    anchor?: string;
    fields: FieldDef[];
}

export const text = (key: string, label: string, max: number, hint?: string): TextField => ({ key, label, type: 'text', max, hint });
export const area = (key: string, label: string, max: number, hint?: string): TextField => ({ key, label, type: 'textarea', max, hint });
export const list = (key: string, label: string, max: number, itemMax: number, addLabel: string, hint?: string): ListFieldDef => ({
    key,
    label,
    type: 'list',
    max,
    itemMax,
    addLabel,
    hint,
});
export const image = (key: string, label: string, hint?: string): ImageFieldDef => ({ key, label, type: 'image', hint });
export const richText = (key: string, label: string, max: number, hint?: string): RichTextFieldDef => ({ key, label, type: 'richtext', max, hint });
export const eyebrow = text('eyebrow', 'Small heading', 40);
