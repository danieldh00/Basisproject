<?php

namespace Tests\Unit\Support;

use App\Support\TextMarks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Markdown marks outside the app: shown in a mail, left out of a push message. */
final class TextMarksTest extends TestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function texts(): array
    {
        return [
            'bold' => ['**Vraag**: kijk even', '<strong>Vraag</strong>: kijk even', 'Vraag: kijk even'],
            'twice on a line' => ['**a** en **b**', '<strong>a</strong> en <strong>b</strong>', 'a en b'],
            'bold around a tag' => ['**@Anna** kijk', '<strong>@Anna</strong> kijk', '@Anna kijk'],
            'italic in bold' => ['**heel *erg* goed**', '<strong>heel <em>erg</em> goed</strong>', 'heel erg goed'],
            'code keeps its marks' => ['typ `**x**`', 'typ <code>**x**</code>', 'typ **x**'],
            'heading' => ["## Getest\r\nAlles", "<strong>Getest</strong><br />\nAlles", "Getest\nAlles"],
            'marks in a heading' => ['## **Getest**', '<strong>Getest</strong>', 'Getest'],
            'a product stays' => ['2*3*4 en 5 * 6', '2*3*4 en 5 * 6', '2*3*4 en 5 * 6'],
            'open mark stays' => ['**niet dicht', '**niet dicht', '**niet dicht'],
            'html is escaped' => ['**<b onclick="x">**', '<strong>&lt;b onclick=&quot;x&quot;&gt;</strong>', '<b onclick="x">'],
        ];
    }

    #[DataProvider('texts')]
    public function test_marks(string $text, string $html, string $plain): void
    {
        $this->assertSame($html, TextMarks::html($text));
        $this->assertSame($plain, TextMarks::plain($text));
    }
}
