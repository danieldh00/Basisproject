<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Microsoft\MicrosoftConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class DefaultMailManagerTest extends TestCase
{
    use RefreshDatabase;

    private function connect(string $stage): void
    {
        MicrosoftConnection::query()->create([
            'tenant_id' => 'tenant-1', 'client_id' => 'client-1', 'app_object_id' => 'obj-1', 'service_principal_id' => 'sp-1',
            'client_secret' => 'secret-1', 'mailbox' => 'dashboard@example.test', 'admin_address' => 'admin@example.test', 'stage' => $stage,
        ]);
    }

    public function test_log_default_switches_to_graph_with_a_verified_koppeling(): void
    {
        config(['mail.default' => 'log']);
        $this->connect(MicrosoftConnection::STAGE_VERIFIED);

        $this->assertSame('graph', Mail::getDefaultDriver());
    }

    public function test_log_default_stays_log_without_a_verified_koppeling(): void
    {
        config(['mail.default' => 'log']);
        $this->connect(MicrosoftConnection::STAGE_MAILBOX);

        $this->assertSame('log', Mail::getDefaultDriver());
    }

    public function test_an_explicit_mailer_always_wins(): void
    {
        config(['mail.default' => 'array']);
        $this->connect(MicrosoftConnection::STAGE_VERIFIED);

        $this->assertSame('array', Mail::getDefaultDriver());
    }
}
