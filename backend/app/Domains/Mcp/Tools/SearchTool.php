<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Search\GlobalSearch;
use App\Domains\Tag\TagName;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('search')]
#[Description('Searches projects, tasks and ideas by name, title, description or code (PRJ-0003, IDE-0007), typo-tolerant. Optionally only items with all given tags. Archived items only with archived = true.')]
final class SearchTool extends Tool
{
    /** Owner only: members and builders get the report tools (ADR 0028). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, GlobalSearch $search): Response
    {
        $tags = $request->get('tags');
        $request->merge(['tags' => TagName::normalizeList($tags ?? [])]);
        $input = $request->validate([
            'query' => ['nullable', 'string', 'max:100'],
            'tags' => ['array', 'list', 'max:'.TagName::MAX_PER_ITEM],
            'tags.*' => ['required', ...TagName::rules()],
            'archived' => ['sometimes', 'boolean'],
        ]);
        $term = trim(McpInput::string($input, 'query') ?? '');
        $tagNames = TagName::fromValidated($input['tags'] ?? []) ?? [];
        if (mb_strlen($term) < 2) {
            if ($tagNames === []) {
                return Response::error(__('mcp.search_needs_term'));
            }
            // Same as the SPA: a term that is too short is left out next to tags.
            $term = '';
        }

        return Response::json($search->search($term, GlobalSearch::KINDS, $tagNames, filter_var($input['archived'] ?? false, FILTER_VALIDATE_BOOLEAN), GlobalSearch::DEFAULT_LIMIT));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Search term, at least 2 characters (may be empty with tags)'),
            'tags' => $schema->array()->items($schema->string())->description('Only items with all these tags, e.g. ["hobby"]'),
            'archived' => $schema->boolean()->description('Include archived projects and ideas (default false)'),
        ];
    }
}
