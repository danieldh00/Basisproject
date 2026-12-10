<?php

namespace App\Domains\Mcp\Skills;

use App\Domains\Mcp\McpRoles;
use App\Domains\Mcp\McpSkill;

/** Skill "melding-bouwen" (resources/mcp-skills/melding-bouwen). */
final class BuildReportSkill extends McpSkill
{
    protected function skillName(): string
    {
        return 'melding-bouwen';
    }

    public function shouldRegister(): bool
    {
        return McpRoles::builder();
    }
}
