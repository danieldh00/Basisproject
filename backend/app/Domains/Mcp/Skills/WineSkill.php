<?php

namespace App\Domains\Mcp\Skills;

use App\Domains\Mcp\McpRoles;
use App\Domains\Mcp\McpSkill;

/** Skill "wijn-toevoegen" (resources/mcp-skills/wijn-toevoegen): how a wine is looked up and delivered (ADR 0066). Owner only. */
final class WineSkill extends McpSkill
{
    protected function skillName(): string
    {
        return 'wijn-toevoegen';
    }

    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }
}
