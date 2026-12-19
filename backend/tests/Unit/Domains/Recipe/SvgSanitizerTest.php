<?php

namespace Tests\Unit\Domains\Recipe;

use App\Domains\Recipe\SvgSanitizer;
use PHPUnit\Framework\TestCase;

final class SvgSanitizerTest extends TestCase
{
    public function test_keeps_plain_shapes(): void
    {
        $clean = SvgSanitizer::clean('<svg viewBox="0 0 300 150"><rect width="300" height="150" fill="#fff7ed"/><circle cx="10" cy="10" r="5" fill="red"/><text x="1" y="2">110°</text></svg>');

        $this->assertNotNull($clean);
        $this->assertStringContainsString('<circle', $clean);
        $this->assertStringContainsString('110°', $clean);
        $this->assertStringContainsString('xmlns="http://www.w3.org/2000/svg"', $clean);
    }

    public function test_strips_scripts_handlers_links_and_styles(): void
    {
        $clean = SvgSanitizer::clean('<svg viewBox="0 0 1 1" onload="alert(1)"><script>alert(1)</script><style>*{}</style><a href="https://evil.example"><circle r="1" onclick="x()"/></a><use href="#a"/><image href="https://evil.example/x.png"/><foreignObject><div/></foreignObject><path d="M0 0" style="fill:red" fill="url(https://evil.example/x)"/><path d="M1 1" fill="url(#g)"/></svg>');

        $this->assertNotNull($clean);
        foreach (['script', 'onload', 'onclick', 'style', 'href', '<a', '<use', '<image', 'foreignObject', 'evil.example', 'alert'] as $needle) {
            $this->assertStringNotContainsString($needle, $clean);
        }
        $this->assertStringContainsString('url(#g)', $clean);
    }

    public function test_refuses_what_is_not_a_usable_svg(): void
    {
        foreach ([
            '',
            'not xml',
            '<div viewBox="0 0 1 1"></div>',
            '<svg><circle r="1"/></svg>',
            '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x "y">]><svg viewBox="0 0 1 1">&x;</svg>',
            '<svg viewBox="0 0 1 1">'.str_repeat(' ', SvgSanitizer::MAX_LENGTH).'</svg>',
        ] as $input) {
            $this->assertNull(SvgSanitizer::clean($input), $input);
        }
    }
}
