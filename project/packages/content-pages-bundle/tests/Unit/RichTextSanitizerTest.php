<?php

declare(strict_types=1);

namespace Artman\ContentPages\Tests\Unit;

use Artman\ContentPages\Html\RichTextSanitizer;
use PHPUnit\Framework\TestCase;

final class RichTextSanitizerTest extends TestCase
{
    private RichTextSanitizer $sanitizer;

    protected function setUp(): void
    {
        $this->sanitizer = new RichTextSanitizer();
    }

    public function testKeepsWhatTheEditorProduces(): void
    {
        $html = '<h2>Про мене</h2><p><strong>Жирний</strong>, <em>курсив</em>, <s>закреслений</s></p>'
            .'<ul><li>один</li></ul><ol><li>два</li></ol><blockquote><p>цитата</p></blockquote><hr />';

        self::assertSame($html, $this->sanitizer->sanitize($html));
    }

    public function testDropsDangerousAndForeignMarkup(): void
    {
        $clean = (string) $this->sanitizer->sanitize(
            '<p onclick="x()" class="MsoNormal" style="color:red">Текст<script>alert(1)</script></p>'
            .'<img src="x" onerror="y()"><a href="javascript:alert(1)">bad</a><iframe src="https://evil"></iframe>',
        );

        // The javascript: URL is gone; what is left is a harmless anchor.
        self::assertSame('<p>Текст</p><a rel="noopener">bad</a>', $clean);
    }

    public function testLinksGetNoopener(): void
    {
        self::assertSame(
            '<p><a href="https://example.com" rel="noopener">site</a></p>',
            $this->sanitizer->sanitize('<p><a href="https://example.com" target="_blank">site</a></p>'),
        );
    }

    public function testHeadingLevelsMapToTheOffered(): void
    {
        self::assertSame('<h2>A</h2><h3>B</h3>', $this->sanitizer->sanitize('<h1>A</h1><h5>B</h5>'));
    }

    public function testEmptyDocumentIsNull(): void
    {
        self::assertNull($this->sanitizer->sanitize('<p></p><p> </p>'));
        self::assertNull($this->sanitizer->sanitize(null));
    }

    public function testPlainTextConversions(): void
    {
        $html = RichTextSanitizer::fromPlainText("Перший абзац\nз переносом.\n\nДругий <абзац> & ще.");
        self::assertSame('<p>Перший абзац<br>з переносом.</p><p>Другий &lt;абзац&gt; &amp; ще.</p>', $html);
        self::assertSame("Перший абзац\nз переносом.\n\nДругий <абзац> & ще.", $this->sanitizer->toPlainText($html));
        self::assertNull(RichTextSanitizer::fromPlainText("  \n "));
    }
}
