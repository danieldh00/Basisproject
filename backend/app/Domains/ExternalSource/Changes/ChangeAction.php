<?php

namespace App\Domains\ExternalSource\Changes;

enum ChangeAction: string
{
    case Create = 'create';
    case Update = 'update';
    case Delete = 'delete';
}
