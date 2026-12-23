<?php

namespace Tests\Feature\Domains\Microsoft;

use App\Domains\Microsoft\Inbound\InboundMessage;
use PHPUnit\Framework\TestCase;

/** The rules for one mail (ADR 0045): who is it, does Microsoft vouch for them, which report, what did they write. */
final class InboundMessageTest extends TestCase
{
    /**
     * @return list<array{name: string, value: string}>
     */
    private static function headers(string ...$pairs): array
    {
        $headers = [];
        foreach ($pairs as $pair) {
            [$name, $value] = explode(': ', $pair, 2);
            $headers[] = ['name' => $name, 'value' => $value];
        }

        return $headers;
    }

    public function test_finds_exactly_one_report_code_in_the_subject(): void
    {
        $this->assertSame(7, InboundMessage::reportNumber('RE: Dashboard: vraag over TAK-0007'));
        $this->assertSame(7, InboundMessage::reportNumber('re: tak-0007 en nog eens TAK-7'));
        $this->assertNull(InboundMessage::reportNumber('Geen code hier'));
        $this->assertNull(InboundMessage::reportNumber('TAK-0001 en TAK-0002'));
        $this->assertTrue(InboundMessage::ambiguous('TAK-0001 en TAK-0002'));
        $this->assertFalse(InboundMessage::ambiguous('TAK-0001'));
        $this->assertNull(InboundMessage::reportNumber('XTAK-0001'));
    }

    public function test_dmarc_pass_for_the_from_domain_vouches_for_the_sender(): void
    {
        $pass = self::headers('Authentication-Results: spf=pass smtp.mailfrom=live.nl; dkim=pass header.d=live.nl; dmarc=pass action=none header.from=live.nl');
        $this->assertTrue(InboundMessage::senderVerified($pass, 'daniel@live.nl', 'dashboard.example'));

        $fail = self::headers('Authentication-Results: spf=fail; dmarc=fail action=none header.from=live.nl');
        $this->assertFalse(InboundMessage::senderVerified($fail, 'daniel@live.nl', 'dashboard.example'));

        // A pass for another domain than the one in From says nothing about this sender.
        $other = self::headers('Authentication-Results: dmarc=pass header.from=attacker.example');
        $this->assertFalse(InboundMessage::senderVerified($other, 'daniel@live.nl', 'dashboard.example'));

        $this->assertFalse(InboundMessage::senderVerified([], 'daniel@live.nl', 'dashboard.example'));
    }

    public function test_only_the_topmost_authentication_results_header_counts(): void
    {
        $forged = self::headers(
            'Authentication-Results: spf=fail; dmarc=fail action=none header.from=live.nl',
            'Authentication-Results: dmarc=pass header.from=live.nl',
        );

        $this->assertFalse(InboundMessage::senderVerified($forged, 'daniel@live.nl', 'dashboard.example'));
    }

    public function test_internal_mail_counts_only_for_the_domain_of_the_mailbox(): void
    {
        $internal = self::headers('X-MS-Exchange-Organization-AuthAs: Internal');

        $this->assertTrue(InboundMessage::senderVerified($internal, 'daniel@dashboard.example', 'dashboard.example'));
        $this->assertFalse(InboundMessage::senderVerified($internal, 'daniel@live.nl', 'dashboard.example'));
        $this->assertFalse(InboundMessage::senderVerified(self::headers('X-MS-Exchange-Organization-AuthAs: Anonymous'), 'daniel@dashboard.example', 'dashboard.example'));
    }

    public function test_the_sender_must_be_the_author(): void
    {
        $same = ['from' => ['emailAddress' => ['address' => 'Daniel@Live.nl']], 'sender' => ['emailAddress' => ['address' => 'daniel@live.nl']]];
        $onBehalf = ['from' => ['emailAddress' => ['address' => 'daniel@live.nl']], 'sender' => ['emailAddress' => ['address' => 'iemand@example.com']]];

        $this->assertTrue(InboundMessage::senderMatchesFrom($same));
        $this->assertFalse(InboundMessage::senderMatchesFrom($onBehalf));
        $this->assertFalse(InboundMessage::senderMatchesFrom([]));
    }

    public function test_automatic_mail_is_recognised(): void
    {
        $this->assertTrue(InboundMessage::isAutomatic(self::headers('Auto-Submitted: auto-replied')));
        $this->assertTrue(InboundMessage::isAutomatic(self::headers('X-Auto-Response-Suppress: All')));
        $this->assertTrue(InboundMessage::isAutomatic(self::headers('Precedence: bulk')));
        $this->assertFalse(InboundMessage::isAutomatic(self::headers('Auto-Submitted: no')));
        $this->assertFalse(InboundMessage::isAutomatic([]));
    }

    public function test_the_body_loses_quotes_signature_and_control_characters(): void
    {
        $text = "Doe maar optie 2.\r\n\r\n\r\n\r\nGroet,\r\nDaniël\x07\r\n\r\nVan: Dashboard <dashboard@example.test>\r\nVerzonden: woensdag\r\nWelke knop?";

        $this->assertSame("Doe maar optie 2.\n\nGroet,\nDaniël", InboundMessage::cleanBody($text));
        $this->assertSame('Ja.', InboundMessage::cleanBody("Ja.\n> geciteerd\n-- \nHandtekening"));
        $this->assertSame('Ja.', InboundMessage::cleanBody("Ja.\n\nOp 9 dec. 2026 om 10:00 schreef Dashboard:\n> vraag"));
        $this->assertSame('', InboundMessage::cleanBody("Van: iemand\nalles geciteerd"));
    }

    public function test_the_body_is_cut_at_the_maximum(): void
    {
        $body = InboundMessage::cleanBody(str_repeat('a', 6000));

        $this->assertSame(InboundMessage::MAX_BODY, mb_strlen($body));
        $this->assertStringEndsWith(' …', $body);
    }

    public function test_only_the_dmarc_result_itself_counts(): void
    {
        foreach ([
            'pass in another field' => 'spf=fail smtp.mailfrom="dmarc=pass header.from=live.nl"; dmarc=fail action=none header.from=live.nl',
            'no domain named' => 'dmarc=pass action=none',
            'domain named by another result' => 'dkim=pass header.d=live.nl header.from=live.nl; dmarc=pass action=none',
            'two verdicts' => 'dmarc=pass header.from=live.nl; dmarc=fail header.from=live.nl',
            'a longer word' => 'dmarc=passed header.from=live.nl',
        ] as $case => $value) {
            $this->assertFalse(InboundMessage::senderVerified(self::headers('Authentication-Results: '.$value), 'daniel@live.nl', 'dashboard.example'), $case);
        }
    }
}
