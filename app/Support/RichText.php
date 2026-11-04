<?php

namespace App\Support;

/**
 * Long-form content (Privacy, blog posts, later service bodies) is stored as
 * the editor's JSON document, never as HTML. Before it is saved it goes
 * through this whitelist, so the website renders only the brand's few block
 * types and marks, and a link can only point to http(s), mailto or tel.
 */
final class RichText
{
    /** Block nodes and the attributes each may keep. */
    private const NODES = [
        'paragraph' => [],
        'heading' => ['level'],
        'bulletList' => [],
        'orderedList' => ['start'],
        'listItem' => [],
        'blockquote' => [],
        'horizontalRule' => [],
        'hardBreak' => [],
        // Blog: a library image (resolved by id on the website) and the quote call to action.
        'image' => ['assetId', 'caption'],
        'quoteCta' => [],
    ];

    /** Nodes without children. */
    private const LEAVES = ['horizontalRule', 'hardBreak', 'image', 'quoteCta'];

    private const CAPTION_MAX = 200;

    private const MARKS = ['bold', 'italic', 'link'];

    private const HEADING_LEVELS = [2, 3];

    /** @return array{type: 'doc', content: list<array<string, mixed>>} */
    public static function empty(): array
    {
        return ['type' => 'doc', 'content' => []];
    }

    /**
     * Builds a document from simple blocks, for defaults written in PHP:
     * `['h2' => 'Title']`, `['p' => 'Text']`, `['ul' => ['One', 'Two']]`.
     *
     * @param  list<array<string, string|list<string>>>  $blocks
     * @return array{type: 'doc', content: list<array<string, mixed>>}
     */
    public static function fromBlocks(array $blocks): array
    {
        $text = fn (string $value) => $value === '' ? [] : [['type' => 'text', 'text' => $value]];
        $content = [];

        foreach ($blocks as $block) {
            $kind = array_key_first($block);
            $value = $block[$kind];
            $content[] = match ($kind) {
                'h2', 'h3' => ['type' => 'heading', 'attrs' => ['level' => (int) $kind[1]], 'content' => $text((string) $value)],
                'ul' => ['type' => 'bulletList', 'content' => array_map(
                    fn (string $item) => ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => $text($item)]]],
                    (array) $value,
                )],
                default => ['type' => 'paragraph', 'content' => $text((string) $value)],
            };
        }

        return ['type' => 'doc', 'content' => $content];
    }

    /**
     * The document reduced to the allowed nodes, marks and attributes. Anything
     * unknown is dropped (an unknown block keeps none of its children).
     *
     * @return array{type: 'doc', content: list<array<string, mixed>>}
     */
    public static function sanitize(mixed $document): array
    {
        if (! is_array($document) || ($document['type'] ?? null) !== 'doc') {
            return self::empty();
        }

        return ['type' => 'doc', 'content' => self::children($document['content'] ?? null)];
    }

    /** All the document's text, for length limits and "is it empty?" checks. */
    public static function plainText(mixed $document): string
    {
        $text = [];
        $walk = function (mixed $node) use (&$walk, &$text): void {
            if (! is_array($node)) {
                return;
            }
            if (($node['type'] ?? null) === 'text' && is_string($node['text'] ?? null)) {
                $text[] = $node['text'];
            }
            foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
                $walk($child);
            }
            if (in_array($node['type'] ?? null, ['paragraph', 'heading'], true)) {
                $text[] = "\n";
            }
        };
        $walk($document);

        return trim(preg_replace("/\n{2,}/", "\n", implode('', $text)) ?? '');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function children(mixed $nodes): array
    {
        if (! is_array($nodes)) {
            return [];
        }

        $clean = [];
        foreach ($nodes as $node) {
            $node = is_array($node) ? self::node($node) : null;
            if ($node !== null) {
                $clean[] = $node;
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>|null
     */
    private static function node(array $node): ?array
    {
        $type = $node['type'] ?? null;

        if ($type === 'text') {
            $text = is_string($node['text'] ?? null) ? $node['text'] : '';
            if ($text === '') {
                return null;
            }
            $marks = self::marks($node['marks'] ?? null);

            return $marks === [] ? ['type' => 'text', 'text' => $text] : ['type' => 'text', 'text' => $text, 'marks' => $marks];
        }

        if (! is_string($type) || ! array_key_exists($type, self::NODES)) {
            return null;
        }

        $clean = ['type' => $type];
        $attrs = self::attrs($type, is_array($node['attrs'] ?? null) ? $node['attrs'] : []);
        // An image is nothing without its library id.
        if ($type === 'image' && ! isset($attrs['assetId'])) {
            return null;
        }
        if ($attrs !== []) {
            $clean['attrs'] = $attrs;
        }
        if (! in_array($type, self::LEAVES, true)) {
            $clean['content'] = self::children($node['content'] ?? null);
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $attrs
     * @return array<string, int|string>
     */
    private static function attrs(string $type, array $attrs): array
    {
        return match ($type) {
            'heading' => ['level' => in_array((int) ($attrs['level'] ?? 2), self::HEADING_LEVELS, true) ? (int) $attrs['level'] : 2],
            'orderedList' => (int) ($attrs['start'] ?? 1) > 1 ? ['start' => (int) $attrs['start']] : [],
            'image' => self::imageAttrs($attrs),
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $attrs
     * @return array{assetId?: int, caption?: string}
     */
    private static function imageAttrs(array $attrs): array
    {
        $id = $attrs['assetId'] ?? null;
        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            return [];
        }
        $clean = ['assetId' => (int) $id];
        $caption = is_string($attrs['caption'] ?? null) ? trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $attrs['caption'])) : '';
        if ($caption !== '') {
            $clean['caption'] = mb_substr($caption, 0, self::CAPTION_MAX);
        }

        return $clean['assetId'] > 0 ? $clean : [];
    }

    /**
     * The library images a document shows, in order, without repeats.
     *
     * @return list<int>
     */
    public static function assetIds(mixed $document): array
    {
        $ids = [];
        $walk = function (mixed $node) use (&$walk, &$ids): void {
            if (! is_array($node)) {
                return;
            }
            if (($node['type'] ?? null) === 'image' && is_int($node['attrs']['assetId'] ?? null)) {
                $ids[] = $node['attrs']['assetId'];
            }
            foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
                $walk($child);
            }
        };
        $walk($document);

        return array_values(array_unique($ids));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function marks(mixed $marks): array
    {
        if (! is_array($marks)) {
            return [];
        }

        $clean = [];
        foreach ($marks as $mark) {
            $type = is_array($mark) ? ($mark['type'] ?? null) : null;
            if (! in_array($type, self::MARKS, true)) {
                continue;
            }
            if ($type === 'link') {
                $href = self::safeHref($mark['attrs']['href'] ?? null);
                if ($href !== null) {
                    $clean[] = ['type' => 'link', 'attrs' => ['href' => $href]];
                }

                continue;
            }
            $clean[] = ['type' => $type];
        }

        return $clean;
    }

    private static function safeHref(mixed $href): ?string
    {
        if (! is_string($href)) {
            return null;
        }
        $href = trim($href);

        // Browsers drop tabs/newlines inside URLs and read `\` as `/`, so `/\evil.com`
        // would become the external `//evil.com`: any whitespace, control or backslash is out.
        // `!== 0` fails closed: preg_match returns false on malformed UTF-8.
        if (preg_match('/[\s\x00-\x1f\x7f\\\\]/u', $href) !== 0) {
            return null;
        }

        // Site-relative paths and anchors are fine; anything else needs a known scheme.
        if (preg_match('#^(/(?!/)|\#)#', $href) === 1) {
            return mb_substr($href, 0, 500);
        }

        return preg_match('#^(https?://|mailto:|tel:)#i', $href) === 1 ? mb_substr($href, 0, 500) : null;
    }
}
