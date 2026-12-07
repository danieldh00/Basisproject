<?php

namespace App\Domains\Tag;

/**
 * The fixed colours of a tag (ADR 0024). The SPA maps each to a chip style from the design tokens.
 */
enum TagColor: string
{
    case Gray = 'gray';
    case Orange = 'orange';
    case Blue = 'blue';
    case Green = 'green';
    case Purple = 'purple';
    case Red = 'red';
}
