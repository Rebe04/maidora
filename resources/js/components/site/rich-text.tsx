import { cn } from '@/lib/utils';
import { type ContentImages, type RichTextDoc, type RichTextNode } from '@/types/content';
import { Link } from '@inertiajs/react';
import { Fragment, type ReactNode } from 'react';
import { SiteImage } from './site-image';
import { SiteButton, Sparkle } from './ui';

function renderText(node: Extract<RichTextNode, { type: 'text' }>, key: number): ReactNode {
    let output: ReactNode = node.text;

    for (const mark of node.marks ?? []) {
        if (mark.type === 'bold') output = <strong>{output}</strong>;
        else if (mark.type === 'italic') output = <em>{output}</em>;
        else if (mark.type === 'link') {
            const { href } = mark.attrs;
            // Site pages navigate with Inertia; everything else is a plain link (external ones in a new tab).
            output = href.startsWith('/') ? (
                <Link href={href}>{output}</Link>
            ) : (
                <a href={href} {...(href.startsWith('http') ? { target: '_blank', rel: 'noopener' } : {})}>
                    {output}
                </a>
            );
        }
    }

    return <Fragment key={key}>{output}</Fragment>;
}

/** All the text inside a node, e.g. a heading's label. */
export function nodeText(node: RichTextNode): string {
    if (node.type === 'text') return node.text;

    return 'content' in node ? node.content.map(nodeText).join('') : '';
}

/** A stable anchor id for a heading (`What we collect` → `what-we-collect`). */
export function headingId(text: string): string {
    return text
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '');
}

export interface HeadingAnchor {
    label: string;
    /** Unique within the document; null when the label has no usable characters. */
    id: string | null;
}

/**
 * Every H2's label and anchor, in document order. Repeated labels get `-2`,
 * `-3`… and no id repeats, including the page's own fixed ids (`reserved`).
 */
export function headingAnchors(doc: RichTextDoc, reserved: readonly string[] = []): HeadingAnchor[] {
    const used = new Set(reserved);

    return doc.content
        .filter((node) => node.type === 'heading' && node.attrs.level === 2)
        .map((node) => {
            const label = nodeText(node);
            const base = headingId(label);
            if (base === '') return { label, id: null };
            let id = base;
            for (let count = 2; used.has(id); count++) id = `${base}-${count}`;
            used.add(id);

            return { label, id };
        });
}

/** The H2 ids to hand out while rendering, in order. */
type AnchorQueue = { ids: (string | null)[]; next: number } | null;

/** The quote card a `quoteCta` block shows (its copy comes from the page, not the post). */
export interface RichTextCta {
    title: string;
    body: string;
    button: string;
    href: string;
}

interface RenderContext {
    anchors: AnchorQueue;
    images: ContentImages;
    cta?: RichTextCta;
}

function renderNodes(nodes: RichTextNode[], context: RenderContext): ReactNode[] {
    // Only top-level H2s take anchors.
    const nested = { ...context, anchors: null };

    return nodes.map((node, index) => {
        switch (node.type) {
            case 'text':
                return renderText(node, index);
            case 'paragraph':
                return <p key={index}>{renderNodes(node.content, nested)}</p>;
            case 'heading':
                return node.attrs.level === 3 ? (
                    <h3 key={index}>{renderNodes(node.content, nested)}</h3>
                ) : (
                    <h2 key={index} id={(context.anchors && context.anchors.ids[context.anchors.next++]) || undefined}>
                        {renderNodes(node.content, nested)}
                    </h2>
                );
            case 'bulletList':
                return <ul key={index}>{renderNodes(node.content, nested)}</ul>;
            case 'orderedList':
                return (
                    <ol key={index} start={node.attrs?.start}>
                        {renderNodes(node.content, nested)}
                    </ol>
                );
            case 'listItem':
                return <li key={index}>{renderNodes(node.content, nested)}</li>;
            case 'blockquote':
                return <blockquote key={index}>{renderNodes(node.content, nested)}</blockquote>;
            case 'horizontalRule':
                return <hr key={index} />;
            case 'hardBreak':
                return <br key={index} />;
            case 'image': {
                // A photo deleted from the library (or not loaded) simply drops out.
                const image = context.images[node.attrs.assetId];
                if (!image) return null;

                return (
                    <figure key={index}>
                        <SiteImage
                            image={image}
                            sizes="(min-width: 768px) 46rem, 100vw"
                            className="rounded-[1.5rem]"
                            style={{ aspectRatio: `${image.width} / ${image.height}` }}
                        />
                        {node.attrs.caption && <figcaption>{node.attrs.caption}</figcaption>}
                    </figure>
                );
            }
            case 'quoteCta':
                return context.cta ? (
                    <aside key={index} className="bg-teal-night relative my-10 overflow-hidden rounded-[1.75rem] px-7 py-8 sm:px-9">
                        <Sparkle aria-hidden="true" className="absolute -right-6 -bottom-8 size-32 text-white/[0.06]" />
                        <p className="font-display relative text-2xl leading-tight text-white">{context.cta.title}</p>
                        <p className="text-linen/80 relative mt-2 text-base leading-relaxed">{context.cta.body}</p>
                        <SiteButton href={context.cta.href} variant="light" className="relative mt-5 no-underline">
                            {context.cta.button}
                        </SiteButton>
                    </aside>
                ) : null;
            default:
                return null;
        }
    });
}

/**
 * Renders a sanitised rich-text document as plain React elements (never
 * `dangerouslySetInnerHTML`), styled by `.rich-text` in app.css. `anchors`
 * gives each H2 the id from `headingAnchors()`, for an "On this page" list.
 */
export function RichText({
    doc,
    anchors = false,
    reservedIds = [],
    images = {},
    cta,
    className,
}: {
    doc: RichTextDoc;
    anchors?: boolean;
    /** Ids already used on the page, so no heading takes one. */
    reservedIds?: readonly string[];
    /** Library images the document's `image` blocks point at, by asset id. */
    images?: ContentImages;
    /** What a `quoteCta` block shows; without it the block renders nothing. */
    cta?: RichTextCta;
    className?: string;
}) {
    const queue: AnchorQueue = anchors ? { ids: headingAnchors(doc, reservedIds).map((anchor) => anchor.id), next: 0 } : null;

    return <div className={cn('rich-text', className)}>{renderNodes(doc.content, { anchors: queue, images, cta })}</div>;
}
