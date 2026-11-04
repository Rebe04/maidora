import { cn } from '@/lib/utils';
import { type RichTextDoc } from '@/types/content';
import { type LibraryAsset, type SiteImageData } from '@/types/media';
import { EditorContent, useEditor, useEditorState, type Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import {
    Bold,
    Heading2,
    Heading3,
    ImagePlus,
    Italic,
    Link2,
    List,
    ListOrdered,
    MessageSquareQuote,
    Quote,
    RotateCcw,
    RotateCw,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { MediaPicker } from './media-picker';
import { EditorImagesContext, MaidoraImage, QuoteCta } from './rich-text-nodes';

interface ToolProps {
    label: string;
    icon: LucideIcon;
    active?: boolean;
    disabled?: boolean;
    onClick: () => void;
}

function Tool({ label, icon: Icon, active = false, disabled = false, onClick }: ToolProps) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            aria-label={label}
            aria-pressed={active}
            title={label}
            className={cn(
                'focus-visible:ring-teal rounded-lg p-1.5 transition-colors focus-visible:ring-2 focus-visible:outline-none disabled:opacity-40',
                active ? 'bg-teal-deep text-white' : 'text-ink hover:bg-mint',
            )}
        >
            <Icon className="size-4" />
        </button>
    );
}

/** Blog-only blocks a field can offer on top of the standard formatting. */
export type RichTextFeature = 'images' | 'cta';

function Toolbar({ editor, features, onAddImage }: { editor: Editor; features: RichTextFeature[]; onAddImage: () => void }) {
    const state = useEditorState({
        editor,
        selector: ({ editor: current }) => ({
            h2: current.isActive('heading', { level: 2 }),
            h3: current.isActive('heading', { level: 3 }),
            bold: current.isActive('bold'),
            italic: current.isActive('italic'),
            bullet: current.isActive('bulletList'),
            ordered: current.isActive('orderedList'),
            quote: current.isActive('blockquote'),
            link: current.isActive('link'),
            canUndo: current.can().undo(),
            canRedo: current.can().redo(),
        }),
    });
    const chain = () => editor.chain().focus();

    const toggleLink = () => {
        if (state.link) {
            chain().extendMarkRange('link').unsetLink().run();

            return;
        }
        const input = window.prompt('Link to (https://…, mailto:…, tel:… or a page like /contact)')?.trim();
        if (!input) return;
        // The server's whitelist would silently drop these on save; say so now instead.
        if (input.startsWith('//') || /\s|\\/.test(input)) {
            window.alert('That link can’t be used. Check there are no spaces, and start it with https://, mailto:, tel: or /');

            return;
        }
        // "example.com" would be dropped by the server's whitelist on save: give it a scheme.
        const href = /^(https?:\/\/|mailto:|tel:|\/|#)/i.test(input) ? input : `https://${input}`;
        chain().extendMarkRange('link').setLink({ href }).run();
    };

    return (
        <div role="toolbar" aria-label="Formatting" className="border-line flex flex-wrap items-center gap-0.5 border-b px-2 py-1.5">
            <Tool label="Heading" icon={Heading2} active={state.h2} onClick={() => chain().toggleHeading({ level: 2 }).run()} />
            <Tool label="Subheading" icon={Heading3} active={state.h3} onClick={() => chain().toggleHeading({ level: 3 }).run()} />
            <span aria-hidden="true" className="bg-line mx-1 h-5 w-px" />
            <Tool label="Bold" icon={Bold} active={state.bold} onClick={() => chain().toggleBold().run()} />
            <Tool label="Italic" icon={Italic} active={state.italic} onClick={() => chain().toggleItalic().run()} />
            <Tool label={state.link ? 'Remove link' : 'Add link'} icon={Link2} active={state.link} onClick={toggleLink} />
            <span aria-hidden="true" className="bg-line mx-1 h-5 w-px" />
            <Tool label="Bulleted list" icon={List} active={state.bullet} onClick={() => chain().toggleBulletList().run()} />
            <Tool label="Numbered list" icon={ListOrdered} active={state.ordered} onClick={() => chain().toggleOrderedList().run()} />
            <Tool label="Quote" icon={Quote} active={state.quote} onClick={() => chain().toggleBlockquote().run()} />
            {features.length > 0 && <span aria-hidden="true" className="bg-line mx-1 h-5 w-px" />}
            {features.includes('images') && <Tool label="Add image" icon={ImagePlus} onClick={onAddImage} />}
            {features.includes('cta') && (
                <Tool label="Add quote card" icon={MessageSquareQuote} onClick={() => chain().insertContent({ type: 'quoteCta' }).run()} />
            )}
            <span aria-hidden="true" className="bg-line mx-1 h-5 w-px" />
            <Tool label="Undo" icon={RotateCcw} disabled={!state.canUndo} onClick={() => chain().undo().run()} />
            <Tool label="Redo" icon={RotateCw} disabled={!state.canRedo} onClick={() => chain().redo().run()} />
        </div>
    );
}

/**
 * The editor for long-form fields. Only the blocks and marks the website
 * renders are offered (the server sanitises to the same whitelist).
 * Loaded lazily, so Tiptap only downloads when a section needs it.
 */
export default function RichTextField({
    id,
    label,
    value,
    onChange,
    max,
    invalid = false,
    features = [],
    images = {},
    onImagePicked,
}: {
    id: string;
    /** Accessible name of the editing area (a `<label for>` can't point at contenteditable). */
    label: string;
    value: RichTextDoc;
    onChange: (next: RichTextDoc) => void;
    max: number;
    invalid?: boolean;
    features?: RichTextFeature[];
    /** Library images the document already shows, so the editor can preview them. */
    images?: Record<number, SiteImageData>;
    /** Told about each image inserted from the library (e.g. for a live preview). */
    onImagePicked?: (image: SiteImageData) => void;
}) {
    // The last document this field emitted, so an outside change (restore, discard) can be told apart.
    const emitted = useRef(JSON.stringify(value));
    const [picking, setPicking] = useState(false);
    // Images picked in this session join the ones the server sent.
    const [picked, setPicked] = useState<Record<number, SiteImageData>>({});
    const known = useMemo(() => ({ ...images, ...picked }), [images, picked]);

    const editor = useEditor({
        immediatelyRender: false,
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },
                code: false,
                codeBlock: false,
                strike: false,
                underline: false,
                link: { openOnClick: false, autolink: true, defaultProtocol: 'https' },
            }),
            ...(features.includes('images') ? [MaidoraImage] : []),
            ...(features.includes('cta') ? [QuoteCta] : []),
        ],
        content: value,
        editorProps: {
            attributes: {
                id,
                'aria-label': label,
                'aria-multiline': 'true',
                role: 'textbox',
                class: 'rich-text rich-text-editor min-h-48 px-4 py-3 focus:outline-none',
            },
        },
        onUpdate: ({ editor: current }) => {
            const next = current.getJSON() as RichTextDoc;
            emitted.current = JSON.stringify(next);
            onChange(next);
        },
    });

    useEffect(() => {
        if (!editor || JSON.stringify(value) === emitted.current) return;
        emitted.current = JSON.stringify(value);
        editor.commands.setContent(value, { emitUpdate: false });
    }, [editor, value]);

    const insertImage = (asset: LibraryAsset) => {
        setPicked((current) => ({ ...current, [asset.id]: asset }));
        onImagePicked?.(asset);
        editor
            ?.chain()
            .focus()
            .insertContent({ type: 'image', attrs: { assetId: asset.id, caption: null } })
            .run();
        setPicking(false);
    };

    return (
        <EditorImagesContext.Provider value={known}>
            <div
                className={cn(
                    'border-input bg-paper focus-within:ring-ring overflow-hidden rounded-md border focus-within:ring-2',
                    invalid && 'border-red-600',
                )}
            >
                {editor ? (
                    <Toolbar editor={editor} features={features} onAddImage={() => setPicking(true)} />
                ) : (
                    <div className="border-line h-10 border-b" />
                )}
                <EditorContent editor={editor} />
            </div>
            {editor && <Counter editor={editor} max={max} />}
            {features.includes('images') && <MediaPicker open={picking} onOpenChange={setPicking} onSelect={insertImage} />}
        </EditorImagesContext.Provider>
    );
}

/** Characters of text, counted like the server does (one separator per block). */
function Counter({ editor, max }: { editor: Editor; max: number }) {
    const length = useEditorState({ editor, selector: ({ editor: current }) => current.getText({ blockSeparator: '\n' }).trim().length });

    return (
        <p className={cn('mt-1 text-right text-xs', length > max ? 'font-semibold text-red-700' : 'text-ink-soft')}>
            {length.toLocaleString('en-AU')} / {max.toLocaleString('en-AU')}
        </p>
    );
}
