<?php

namespace App\Domains\Idea;

/**
 * Idea status (ADR 0015). Labels are Dutch in the SPA: Nieuw, Uitwerken, Geparkeerd, Omgezet.
 * Converted is only reached through the convert action, never set directly.
 */
enum IdeaStatus: string
{
    case New = 'new';
    case Exploring = 'exploring';
    case Parked = 'parked';
    case Converted = 'converted';
}
