<?php

namespace App\Domains\Project;

/**
 * Project status; one column per status on the board (ADR 0007). Labels are Dutch in the SPA.
 */
enum ProjectStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
    case OnHold = 'on_hold';
    case Done = 'done';
}
