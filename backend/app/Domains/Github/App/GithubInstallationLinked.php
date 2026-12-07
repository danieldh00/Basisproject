<?php

namespace App\Domains\Github\App;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The GitHub App is installed (or the installation changed): other domains react, the Project domain turns the
 * chosen repositories into projects (ADR 0021). Github itself knows nothing about projects.
 */
final class GithubInstallationLinked
{
    use Dispatchable;
}
