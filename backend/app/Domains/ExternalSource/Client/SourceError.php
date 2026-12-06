<?php

namespace App\Domains\ExternalSource\Client;

/**
 * Why talking to a source failed, stored on the source (sync) or on a change (write). Short codes only;
 * the SPA shows the Dutch text. Never contains a secret or a remote message.
 */
enum SourceError: string
{
    case NoSecret = 'no_secret';
    case Unauthorized = 'unauthorized';
    case Forbidden = 'forbidden';
    case NotFound = 'not_found';
    case RateLimited = 'rate_limited';
    case Unreachable = 'unreachable';
    case InvalidResponse = 'invalid_response';
    case UnsupportedContract = 'unsupported_contract';
    case Rejected = 'rejected';
    case VersionConflict = 'version_conflict';
}
