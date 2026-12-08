<?php

namespace App\Domains\Team;

/**
 * Role of an account (ADR 0026). There is one owner; members are invited by the owner and only see their projects.
 * A builder is an account for an AI builder (its own Claude): it sees no screens apart from its own account and works
 * through the builder tools over MCP (ADR 0028).
 */
enum UserRole: string
{
    case Owner = 'owner';
    case Member = 'member';
    case Builder = 'builder';

    /** Roles the owner can give to an invited account. */
    public const array INVITABLE = ['member', 'builder'];
}
