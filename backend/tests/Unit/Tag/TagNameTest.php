<?php

namespace Tests\Unit\Tag;

use App\Domains\Tag\TagName;
use PHPUnit\Framework\TestCase;

class TagNameTest extends TestCase
{
    public function test_a_decomposed_accent_becomes_the_same_tag_as_a_composed_one(): void
    {
        $decomposed = "cafe\u{0301}";
        $composed = "caf\u{00E9}";

        $this->assertSame($composed, TagName::normalize($decomposed));
        $this->assertSame(1, preg_match(TagName::PATTERN, TagName::normalize($decomposed)));
    }

    public function test_hash_spaces_and_case_are_normalized(): void
    {
        $this->assertSame('home-assistant', TagName::normalize('  #Home   Assistant '));
        $this->assertSame('werk', TagName::normalize("\u{00A0}#werk\u{00A0}"));
    }

    public function test_a_list_drops_names_that_are_the_same_after_normalizing(): void
    {
        $this->assertSame(['werk', 'thuis'], TagName::normalizeList(['Werk', '#werk', 'thuis']));
        $this->assertSame('werk', TagName::normalizeList('werk'));
    }
}
