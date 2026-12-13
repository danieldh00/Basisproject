<?php

namespace Tests\Feature\Domains\Mcp;

use App\Domains\Mcp\UseEnglishLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class UseEnglishLocaleTest extends TestCase
{
    #[Test]
    public function mcp_requests_are_answered_in_english(): void
    {
        App::setLocale('nl');

        (new UseEnglishLocale)->handle(Request::create('/mcp', 'POST'), static fn (): Response => new Response);

        $this->assertSame('en', App::getLocale());
        $this->assertStringStartsWith('Request not found', (string) __('reports.not_found'));
    }
}
