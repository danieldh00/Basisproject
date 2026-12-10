<?php

namespace App\Domains\Mcp;

use Laravel\Mcp\Server\Skill;

/**
 * A skill served over MCP (ADR 0043): guidance the client loads on demand, kept in resources/mcp-skills/<name>/SKILL.md
 * and updated together with the server, so nobody pastes a prompt. Like a tool, a skill only shows up for the roles
 * that can use the tools it talks about (shouldRegister, see McpRoles).
 */
abstract class McpSkill extends Skill
{
    /** Skill directory name = the `name` in the SKILL.md frontmatter. */
    abstract protected function skillName(): string;

    public function path(): string
    {
        return 'mcp-skills/'.$this->skillName();
    }
}
