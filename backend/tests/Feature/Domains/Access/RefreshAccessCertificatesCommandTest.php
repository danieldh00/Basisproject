<?php

namespace Tests\Feature\Domains\Access;

use App\Domains\Access\AccessCertificates;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use RuntimeException;
use Tests\TestCase;

/** access:refresh-certs and AccessCertificates::refresh (ADR 0013). */
final class RefreshAccessCertificatesCommandTest extends TestCase
{
    use AccessTestKeys;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccess();
    }

    public function test_refresh_command_stores_public_certs(): void
    {
        Cache::forget('access:certs');
        Http::fake(['team.cloudflareaccess.com/cdn-cgi/access/certs' => Http::response([
            'keys' => [],
            'public_certs' => [['kid' => 'kid-1', 'cert' => self::$cert], ['kid' => 'bad', 'cert' => 'not a cert']],
        ])]);

        $command = $this->artisan('access:refresh-certs');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertSuccessful()->run();

        $this->assertSame(['kid-1' => self::$cert], app(AccessCertificates::class)->cached());
    }

    public function test_refresh_without_usable_certs_fails_and_keeps_the_old_keys(): void
    {
        Http::fake(['*' => Http::response(['public_certs' => []])]);

        $this->expectException(RuntimeException::class);

        try {
            app(AccessCertificates::class)->refresh(self::TEAM);
        } finally {
            $this->assertSame(['kid-1' => self::$cert], app(AccessCertificates::class)->cached());
        }
    }

    public function test_refresh_command_logs_an_error_when_cloudflare_is_unreachable(): void
    {
        Http::fake(['*' => Http::response('', 502)]);
        $errors = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$errors): void {
            if ($event->level === 'error') {
                $errors[] = $event->message;
            }
        });

        $command = $this->artisan('access:refresh-certs');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertFailed()->run();

        $this->assertSame(['Access-sleutels ophalen mislukt'], $errors);
        $this->assertSame(['kid-1' => self::$cert], app(AccessCertificates::class)->cached());
    }
}
