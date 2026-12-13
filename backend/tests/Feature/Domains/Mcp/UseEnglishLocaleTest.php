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

    #[Test]
    public function keys_reachable_over_mcp_are_translated_not_returned_raw(): void
    {
        App::setLocale('en');

        foreach (['tasks.github_managed', 'tasks.report_managed', 'tasks.limit', 'tasks.section_limit', 'tasks.report_comments', 'tasks.report_task', 'tasks.comment_limit', 'team.blocked', 'team.not_found', 'team.owner_only', 'tags.changed_concurrently'] as $key) {
            $this->assertNotSame($key, __($key), $key);
            $this->assertSame(__($key), trans($key, [], 'en'), $key.' needs an English text');
        }
    }
}
