<?php

namespace Tests\Feature\Domains\Report;

use App\Domains\Mcp\Tools\Reports\ReportTemplate;

/** Arguments for create-request with every question of the template answered (ADR 0040), so a test only sets what it is about. */
final class ReportArguments
{
    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function filled(array $arguments): array
    {
        $answers = ['priority' => 'normaal', 'device' => 'pc', 'no_screenshot_reason' => 'Test zonder afbeelding.'];
        foreach (array_keys(ReportTemplate::QUESTIONS) as $key) {
            $answers[$key] = 'Antwoord op '.$key;
        }

        return [...$answers, ...$arguments];
    }
}
