<?php

namespace App\Domains\Mcp\Skills;

use App\Domains\Mcp\McpRoles;
use App\Domains\Mcp\McpSkill;

/** Skill "recept-maken" (resources/mcp-skills/recept-maken): how a recipe must be delivered (ADR 0054). Owner only. */
final class RecipeSkill extends McpSkill
{
    protected function skillName(): string
    {
        return 'recept-maken';
    }

    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }
}
