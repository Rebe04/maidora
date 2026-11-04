import { type SiteImageData } from '@/types/media';
import { mergeAttributes, Node, NodeViewWrapper, ReactNodeViewRenderer, type ReactNodeViewProps } from '@tiptap/react';
import { ImageOff, MessageSquareQuote, X } from 'lucide-react';
import { createContext, useContext } from 'react';

/** Library images the editor can preview, by asset id (the document only stores the id). */
export const EditorImagesContext = createContext<Record<number, SiteImageData>>({});

/** Inputs and buttons inside a block keep their own keys (Backspace edits the caption, not the document). */
const stopEvent = ({ event }: { event: Event }) => event.target instanceof HTMLInputElement || event.target instanceof HTMLButtonElement;

function ImageView({ node, updateAttributes, deleteNode, selected }: ReactNodeViewProps) {
    const images = useContext(EditorImagesContext);
    const assetId = node.attrs.assetId as number | null;
    const image = assetId ? images[assetId] : undefined;

    return (
        <NodeViewWrapper as="figure" className={`not-prose group relative my-6 rounded-xl ${selected ? 'ring-teal ring-2' : ''}`}>
            {image ? (
                <img
                    data-drag-handle
                    src={image.url}
                    alt={image.alt}
                    className="w-full rounded-xl object-cover"
                    style={{ aspectRatio: `${image.width} / ${image.height}` }}
                />
            ) : (
                <div data-drag-handle className="bg-linen text-ink-soft flex h-40 items-center justify-center gap-2 rounded-xl text-sm">
                    <ImageOff aria-hidden="true" className="size-4" />
                    This image is no longer in the library.
                </div>
            )}
            <input
                type="text"
                value={(node.attrs.caption as string | null) ?? ''}
                onChange={(event) => updateAttributes({ caption: event.target.value || null })}
                maxLength={200}
                placeholder="Add a caption (optional)"
                aria-label="Image caption"
                className="border-line text-ink-soft placeholder:text-ink-soft/60 focus:border-teal mt-2 w-full border-b bg-transparent py-1 text-center text-sm focus:outline-none"
            />
            <button
                type="button"
                onClick={deleteNode}
                className={`bg-paper/90 text-ink hover:bg-paper absolute top-2 right-2 flex size-8 items-center justify-center rounded-full shadow transition-opacity group-focus-within:opacity-100 group-hover:opacity-100 focus-visible:opacity-100 ${selected ? 'opacity-100' : 'opacity-0'}`}
            >
                <X aria-hidden="true" className="size-4" />
                <span className="sr-only">Remove image</span>
            </button>
        </NodeViewWrapper>
    );
}

function QuoteCtaView({ deleteNode, selected }: ReactNodeViewProps) {
    return (
        <NodeViewWrapper
            data-drag-handle
            className={`not-prose group bg-teal-night text-linen relative my-6 flex items-center gap-3 rounded-xl px-5 py-4 ${selected ? 'ring-teal ring-2' : ''}`}
        >
            <MessageSquareQuote aria-hidden="true" className="text-mint size-5 shrink-0" />
            <span className="text-sm">
                <strong className="text-white">Quote card.</strong> Shows the “Get a quote” card set in Pages → Blog.
            </span>
            <button
                type="button"
                onClick={deleteNode}
                className="ml-auto flex size-8 shrink-0 items-center justify-center rounded-full hover:bg-white/10"
            >
                <X aria-hidden="true" className="size-4" />
                <span className="sr-only">Remove quote card</span>
            </button>
        </NodeViewWrapper>
    );
}

/** A library image inside a post. Mirrors the `image` node in `App\Support\RichText`. */
export const MaidoraImage = Node.create({
    name: 'image',
    group: 'block',
    atom: true,
    draggable: true,
    addAttributes() {
        return {
            assetId: {
                default: null,
                parseHTML: (element) => Number(element.getAttribute('data-asset-id')) || null,
                renderHTML: (attributes) => ({ 'data-asset-id': attributes.assetId }),
            },
            caption: {
                default: null,
                parseHTML: (element) => element.getAttribute('data-caption'),
                renderHTML: (attributes) => (attributes.caption ? { 'data-caption': attributes.caption } : {}),
            },
        };
    },
    parseHTML() {
        return [{ tag: 'figure[data-asset-id]' }];
    },
    renderHTML({ HTMLAttributes }) {
        return ['figure', mergeAttributes(HTMLAttributes)];
    },
    addNodeView() {
        return ReactNodeViewRenderer(ImageView, { stopEvent });
    },
});

/** The quote call to action inside a post. Mirrors the `quoteCta` node in `App\Support\RichText`. */
export const QuoteCta = Node.create({
    name: 'quoteCta',
    group: 'block',
    atom: true,
    draggable: true,
    parseHTML() {
        return [{ tag: 'div[data-quote-cta]' }];
    },
    renderHTML() {
        return ['div', { 'data-quote-cta': '' }];
    },
    addNodeView() {
        return ReactNodeViewRenderer(QuoteCtaView, { stopEvent });
    },
});
