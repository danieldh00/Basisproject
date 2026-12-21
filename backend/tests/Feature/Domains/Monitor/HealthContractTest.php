<?php

namespace Tests\Feature\Domains\Monitor;

use App\Domains\Monitor\Client\HealthParser;
use App\Domains\Monitor\Client\LogText;
use App\Domains\Monitor\Client\MonitorFailure;
use App\Domains\Monitor\MonitorUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The health contract (ADR 0071): what the parser accepts and refuses, how log text is cleaned, and which addresses are allowed.
 */
final class HealthContractTest extends TestCase
{
    public function test_a_valid_health_answer_is_read(): void
    {
        $result = HealthParser::health(['contract' => 1, 'status' => 'ok', 'version' => '1.2.3', 'checks' => [['name' => 'db', 'status' => 'ok', 'detail' => 'fine', 'latency_ms' => 3]]]);

        $this->assertSame('up', $result['state']);
        $this->assertSame('1.2.3', $result['version']);
        $this->assertSame([['name' => 'db', 'status' => 'ok', 'detail' => 'fine']], $result['details']);
        $this->assertSame('up', HealthParser::health(['contract' => 1, 'status' => 'ok'])['state']);
    }

    /** @return array<string, array{mixed, string}> */
    public static function badHealth(): array
    {
        return [
            'not json' => ['nope', 'invalid_response'],
            'a list' => [[1, 2], 'invalid_response'],
            'no contract' => [['status' => 'ok'], 'unsupported_contract'],
            'newer contract' => [['contract' => 2, 'status' => 'ok'], 'unsupported_contract'],
            'string contract' => [['contract' => '1', 'status' => 'ok'], 'unsupported_contract'],
            'unknown status' => [['contract' => 1, 'status' => 'fine'], 'invalid_response'],
            'checks not a list' => [['contract' => 1, 'status' => 'ok', 'checks' => ['db' => 'ok']], 'invalid_response'],
            'bad check' => [['contract' => 1, 'status' => 'ok', 'checks' => [['name' => 'db', 'status' => 'great']]], 'invalid_response'],
            'too many checks' => [['contract' => 1, 'status' => 'ok', 'checks' => array_fill(0, 31, ['name' => 'x', 'status' => 'ok'])], 'invalid_response'],
        ];
    }

    #[DataProvider('badHealth')]
    public function test_a_deviating_health_answer_is_refused(mixed $json, string $code): void
    {
        try {
            HealthParser::health($json);
            $this->fail('Expected a MonitorFailure');
        } catch (MonitorFailure $e) {
            $this->assertSame($code, $e->reason);
        }
    }

    public function test_log_entries_are_filtered_cut_and_given_a_stable_fingerprint(): void
    {
        $page = HealthParser::logs(['contract' => 1, 'next_cursor' => 'abc', 'entries' => [
            ['id' => '1', 'level' => 'CRITICAL', 'time' => '2026-12-21T07:00:00+02:00', 'message' => 'Order 12 failed '.str_repeat('x', 600)],
            ['id' => '2', 'level' => 'critical', 'time' => '2026-12-21T05:00:00Z', 'message' => 'Order 98 failed '.str_repeat('x', 600)],
            ['id' => '3', 'level' => 'warning', 'time' => '2026-12-21T05:00:00Z', 'message' => 'ignored'],
            ['id' => '4', 'level' => 'critical', 'time' => '2026-12-21T05:00:00Z', 'message' => 'Own key', 'fingerprint' => 'same'],
        ]], 'critical');

        $this->assertCount(3, $page->entries);
        $this->assertSame('abc', $page->cursor);
        $this->assertSame('2026-12-21 05:00', $page->entries[0]->time->format('Y-m-d H:i'));
        $this->assertLessThanOrEqual(500, mb_strlen($page->entries[0]->message));
        $this->assertSame($page->entries[0]->fingerprint, $page->entries[1]->fingerprint);
        $this->assertSame(substr(hash('sha256', 'same'), 0, 40), $page->entries[2]->fingerprint);
    }

    public function test_the_cursor_stays_when_the_answer_has_none(): void
    {
        $this->assertSame('old', HealthParser::logs(['contract' => 1, 'entries' => []], 'error', 'old')->cursor);
        $this->assertNull(HealthParser::logs(['contract' => 1, 'entries' => [], 'next_cursor' => null], 'error')->cursor);
    }

    /** @return array<string, array{mixed}> */
    public static function badLogs(): array
    {
        return [
            'no entries' => [['contract' => 1]],
            'bad time' => [['contract' => 1, 'entries' => [['level' => 'critical', 'time' => 'yesterday-ish', 'message' => 'x']]]],
            'missing message' => [['contract' => 1, 'entries' => [['level' => 'critical', 'time' => '2026-12-21T05:00:00Z']]]],
            'cursor with spaces' => [['contract' => 1, 'entries' => [], 'next_cursor' => 'a b']],
            'too many entries' => [['contract' => 1, 'entries' => array_fill(0, 201, ['level' => 'critical', 'time' => '2026-12-21T05:00:00Z', 'message' => 'x'])]],
        ];
    }

    #[DataProvider('badLogs')]
    public function test_a_deviating_log_answer_is_refused(mixed $json): void
    {
        $this->expectException(MonitorFailure::class);
        HealthParser::logs($json, 'error');
    }

    public function test_log_text_loses_secrets_and_control_characters(): void
    {
        $clean = LogText::clean("token=abc123 Authorization: Bearer abc.def-ghi\x00 key ".str_repeat('A1', 20).' ok', 500);

        $this->assertStringNotContainsString('abc123', $clean);
        $this->assertStringNotContainsString('abc.def', $clean);
        $this->assertStringNotContainsString("\x00", $clean);
        $this->assertStringNotContainsString('A1A1A1', $clean);
        $this->assertStringContainsString('ok', $clean);
        $this->assertSame('abcd…', LogText::clean('abcdefgh', 5));
    }

    /** @return array<string, array{string, bool}> */
    public static function addresses(): array
    {
        return [
            'https' => ['https://app.example/health', true],
            'http with port' => ['http://app.example:8080/h?x=1', true],
            'lan address' => ['http://192.168.1.20/health', true],
            'public ip' => ['https://93.184.216.34/', true],
            'loopback' => ['http://127.0.0.1/', false],
            'loopback v6' => ['http://[::1]/', false],
            'mapped loopback' => ['http://[::ffff:127.0.0.1]/', false],
            'metadata' => ['http://169.254.169.254/', false],
            'unspecified' => ['http://0.0.0.0/', false],
            'localhost' => ['http://localhost/', false],
            'user info' => ['https://a:b@app.example/', false],
            'other scheme' => ['file:///etc/passwd', false],
            'spaces' => ['https://app.example/a b', false],
            'no host' => ['https:///x', false],
            'underscore host' => ['https://under_score.example/', false],
        ];
    }

    #[DataProvider('addresses')]
    public function test_which_addresses_are_acceptable(string $url, bool $accepted): void
    {
        $this->assertSame($accepted, MonitorUrl::acceptable($url));
    }
}
