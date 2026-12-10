<?php

namespace App\Domains\Mcp\Skills;

use App\Domains\Mcp\McpRoles;
use App\Domains\Mcp\McpSkill;

/** Skill "melding-maken" (resources/mcp-skills/melding-maken). */
final class MakeReportSkill extends McpSkill
{
    protected function directory(): string
    {
        return 'melding-maken';
    }

    public function shouldRegister(): bool
    {
        return McpRoles::reporter();
    }
}
