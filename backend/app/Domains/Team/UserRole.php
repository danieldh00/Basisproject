<?php

namespace App\Domains\Team;

/**
 * Role of an account (ADR 0026). There is one owner; members are invited by the owner and only see their projects.
 * A builder is an account for an AI builder (its own Claude): it sees no screens apart from its own account and works
 * through the builder tools over MCP (ADR 0028). A recipes account (ADR 0062) is a person who only reads recipes and
 * cooks in the mobile app: no projects, no reports, no MCP.
 */
enum UserRole: string
{
    case Owner = 'owner';
    case Member = 'member';
    case Builder = 'builder';
    case Recipes = 'recipes';

    /** Roles the owner can give to an invited account. */
    public const array INVITABLE = ['member', 'builder', 'recipes'];
}
