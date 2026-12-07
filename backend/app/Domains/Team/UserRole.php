<?php

namespace App\Domains\Team;

/**
 * Role of an account (ADR 0026). There is one owner; members are invited by the owner and only see their projects.
 * A builder is an account for an AI builder (its own Claude): it sees no screens apart from its own account. Reaching
 * its projects through builder tools over MCP is planned (ADR 0026); until then /mcp is owner-only.
 */
enum UserRole: string
{
    case Owner = 'owner';
    case Member = 'member';
    case Builder = 'builder';

    /** Roles the owner can give to an invited account. */
    public const array INVITABLE = ['member', 'builder'];
}
