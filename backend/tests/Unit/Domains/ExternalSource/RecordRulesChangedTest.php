<?php

namespace Tests\Unit\Domains\ExternalSource;

use App\Domains\ExternalSource\Changes\RecordRules;
use PHPUnit\Framework\TestCase;

final class RecordRulesChangedTest extends TestCase
{
    public function test_only_real_changes_count(): void
    {
        $current = ['pages' => 5.0, 'extra' => ['b' => 1, 'a' => [2, 3]], 'title' => 'Dune', 'list' => [1, 2]];
        $sent = ['pages' => 5, 'extra' => ['a' => [2, 3], 'b' => 1], 'title' => 'Dune 2', 'list' => [2, 1], 'new' => null];

        $this->assertSame(['title' => 'Dune 2', 'list' => [2, 1], 'new' => null], RecordRules::changed($sent, $current));
    }
}
