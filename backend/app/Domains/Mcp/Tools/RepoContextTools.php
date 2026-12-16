<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpRoles;
use App\Domains\Mcp\Tools\Tasks\TaskToolSupport;
use Laravel\Mcp\Response;

/**
 * Shared by get-repo-context and search-repo (ADR 0052): the owner and builders, on the projects they see.
 */
trait RepoContextTools
{
    use TaskToolSupport;

    /** The owner and builders; members and reporters get no repository content, only the overlap hint. */
    public function shouldRegister(): bool
    {
        return McpRoles::builder();
    }

    private function noSnapshot(): Response
    {
        return Response::error('No repository snapshot for this project yet. Either no GitHub repository is linked, or the first read has not run (it runs every ten minutes). Ask the owner, or look at the repository itself.');
    }
}
