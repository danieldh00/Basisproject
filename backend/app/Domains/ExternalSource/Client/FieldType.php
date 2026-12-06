<?php

namespace App\Domains\ExternalSource\Client;

/**
 * Field types of contract 1.x. A minor version may add types: an unknown type is kept and shown read-only,
 * so a newer source never breaks the dashboard.
 */
enum FieldType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Number = 'number';
    case Integer = 'integer';
    case Boolean = 'boolean';
    case Datetime = 'datetime';
    case Duration = 'duration';
    case Enum = 'enum';
    case Reference = 'reference';
    case Json = 'json';
}
