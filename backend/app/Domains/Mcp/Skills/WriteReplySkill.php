<?php

namespace App\Domains\Mcp\Skills;

use App\Domains\Mcp\McpRoles;
use App\Domains\Mcp\McpSkill;

/** Skill "reactie-schrijven" (resources/mcp-skills/reactie-schrijven). */
final class WriteReplySkill extends McpSkill
{
    protected function skillName(): string
    {
        return 'reactie-schrijven';
    }

    public function shouldRegister(): bool
    {
        return McpRoles::anyone();
    }
}
