<?php

namespace App\Domains\Github;

/**
 * Why the last issue sync failed, stored on the project. The SPA shows the Dutch text per code.
 */
enum GithubSyncError: string
{
    case NoToken = 'no_token';
    case Unauthorized = 'unauthorized';
    case NotFound = 'not_found';
    case RateLimited = 'rate_limited';
    case Unreachable = 'unreachable';
    case InvalidResponse = 'invalid_response';
    case TaskLimit = 'task_limit';
}
