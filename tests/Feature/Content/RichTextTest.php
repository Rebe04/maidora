<?php

namespace Tests\Feature\Content;

use App\Content\PageSchema;
use App\Rules\RichTextDocument;
use App\Support\RichText;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class RichPage extends PageSchema
{
    public const KEY = 'rich';

    public static function defaults(): array
    {
        return ['body' => ['text' => RichText::fromBlocks([['p' => 'Default']])]];
    }

    public static function rules(bool $draft = false): array
    {
        return [];
    }
}

class RichTextTest extends TestCase
{
    private function text(string $text, array $marks = []): array
    {
        return $marks === [] ? ['type' => 'text', 'text' => $text] : ['type' => 'text', 'text' => $text, 'marks' => $marks];
    }

    public function test_sanitize_keeps_the_allowed_structure(): void
    {
        $doc = [
            'type' => 'doc',
            'content' => [
                ['type' => 'heading', 'attrs' => ['level' => 3, 'id' => 'x'], 'content' => [$this->text('Title')]],
                ['type' => 'paragraph', 'content' => [
                    $this->text('Bold', [['type' => 'bold']]),
                    ['type' => 'hardBreak'],
                    $this->text('Link', [['type' => 'link', 'attrs' => ['href' => 'https://maidora.com.au', 'target' => '_blank', 'onclick' => 'x']]]),
                ]],
                ['type' => 'orderedList', 'attrs' => ['start' => 3], 'content' => [
                    ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [$this->text('Item')]]]],
                ]],
                ['type' => 'blockquote', 'content' => [['type' => 'paragraph', 'content' => [$this->text('Quote')]]]],
                ['type' => 'horizontalRule', 'content' => [$this->text('ignored')]],
            ],
        ];

        $this->assertSame([
            'type' => 'doc',
            'content' => [
                ['type' => 'heading', 'attrs' => ['level' => 3], 'content' => [$this->text('Title')]],
                ['type' => 'paragraph', 'content' => [
                    $this->text('Bold', [['type' => 'bold']]),
                    ['type' => 'hardBreak'],
                    $this->text('Link', [['type' => 'link', 'attrs' => ['href' => 'https://maidora.com.au']]]),
                ]],
                ['type' => 'orderedList', 'attrs' => ['start' => 3], 'content' => [
                    ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [$this->text('Item')]]]],
                ]],
                ['type' => 'blockquote', 'content' => [['type' => 'paragraph', 'content' => [$this->text('Quote')]]]],
                ['type' => 'horizontalRule'],
            ],
        ], RichText::sanitize($doc));
    }

    public function test_sanitize_drops_unknown_nodes_marks_and_unsafe_links(): void
    {
        $doc = RichText::sanitize([
            'type' => 'doc',
            'content' => [
                ['type' => 'image', 'attrs' => ['src' => 'x.png']],
                ['type' => 'codeBlock', 'content' => [$this->text('rm -rf')]],
                ['type' => 'heading', 'attrs' => ['level' => 1], 'content' => [$this->text('H1 becomes H2')]],
                ['type' => 'paragraph', 'content' => [
                    $this->text('a', [['type' => 'underline'], ['type' => 'italic']]),
                    $this->text('b', [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]),
                    $this->text('c', [['type' => 'link', 'attrs' => ['href' => '//evil.example']]]),
                    $this->text('d', [['type' => 'link', 'attrs' => ['href' => '/contact']]]),
                    $this->text('e', [['type' => 'link', 'attrs' => ['href' => 'mailto:hi@maidora.com.au']]]),
                    $this->text(''),
                    'not a node',
                ]],
            ],
        ]);

        $this->assertSame([
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [$this->text('H1 becomes H2')]],
            ['type' => 'paragraph', 'content' => [
                $this->text('a', [['type' => 'italic']]),
                $this->text('b'),
                $this->text('c'),
                $this->text('d', [['type' => 'link', 'attrs' => ['href' => '/contact']]]),
                $this->text('e', [['type' => 'link', 'attrs' => ['href' => 'mailto:hi@maidora.com.au']]]),
            ]],
        ], $doc['content']);
        foreach (['/\\evil.example', "/\t/evil.example", "/\n/evil.example", '\\/\\/evil.example', 'JaVaScRiPt:alert(1)', "java\tscript:alert(1)", 'https://ok.example/a b'] as $href) {
            $link = RichText::sanitize(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
                $this->text('x', [['type' => 'link', 'attrs' => ['href' => $href]]]),
            ]]]]);
            $this->assertSame([$this->text('x')], $link['content'][0]['content'], $href);
        }
        $this->assertSame(RichText::empty(), RichText::sanitize('<p>html</p>'));
        $this->assertSame(RichText::empty(), RichText::sanitize(['type' => 'paragraph']));
    }

    public function test_plain_text_and_blocks(): void
    {
        $doc = RichText::fromBlocks([['h2' => 'Title'], ['p' => 'One two.'], ['ul' => ['A', 'B']]]);

        $this->assertSame("Title\nOne two.\nA\nB", RichText::plainText($doc));
        $this->assertSame('', RichText::plainText(RichText::empty()));
    }

    public function test_rule_requires_text_when_publishing_and_caps_length(): void
    {
        $valid = fn (mixed $value, bool $required) => Validator::make(['body' => $value], ['body' => [new RichTextDocument(10, $required)]])->passes();

        $this->assertTrue($valid(RichText::fromBlocks([['p' => 'Short']]), true));
        $this->assertFalse($valid(RichText::empty(), true));
        $this->assertTrue($valid(RichText::empty(), false));
        $this->assertFalse($valid(RichText::fromBlocks([['p' => 'Far too long for ten']]), false));
        $this->assertFalse($valid('<p>html</p>', false));
    }

    public function test_hydrate_sanitizes_rich_text_fields(): void
    {
        $content = RichPage::hydrate(['body' => ['text' => [
            'type' => 'doc',
            'content' => [['type' => 'script', 'content' => [$this->text('x')]], ['type' => 'paragraph', 'content' => [$this->text('Kept')]]],
        ]]]);

        $this->assertSame(RichText::fromBlocks([['p' => 'Kept']]), $content['body']['text']);
        $this->assertSame(RichText::empty(), RichPage::hydrate(['body' => ['text' => 'plain']])['body']['text']);
        $this->assertSame(RichPage::defaults(), RichPage::hydrate(null));
    }
}
