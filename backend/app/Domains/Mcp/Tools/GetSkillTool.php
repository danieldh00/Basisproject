<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Mcp\McpSkill;
use App\Domains\Mcp\Skills\BuildReportSkill;
use App\Domains\Mcp\Skills\MakeReportSkill;
use App\Domains\Mcp\Skills\RecipeSkill;
use App\Domains\Mcp\Skills\WineSkill;
use App\Domains\Mcp\Skills\WriteReplySkill;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * Fallback for clients that do not load MCP skills (ADR 0043): returns the text of a skill the user may use, so the
 * rules reach every client. Same files and same role filter as the skills themselves.
 */
#[IsReadOnly]
#[Name('get-skill')]
#[Description('Returns the text of a skill with working rules: melding-maken (file a request), melding-bouwen (pick up requests and tasks) reactie-schrijven (how to write a comment) recept-maken (how to deliver a recipe, owner only) or wijn-toevoegen (how to add and judge a wine, owner only). Read the skill before doing the work if your client does not load skills itself. Without a name you get all skills for your role at once.')]
final class GetSkillTool extends Tool
{
    /** @var list<class-string<McpSkill>> */
    private const array SKILLS = [MakeReportSkill::class, BuildReportSkill::class, WriteReplySkill::class, RecipeSkill::class, WineSkill::class];

    public function shouldRegister(): bool
    {
        return McpRoles::anyone();
    }

    public function handle(Request $request): Response
    {
        $input = $request->validate(['skill' => ['sometimes', 'nullable', 'string', 'max:64']]);
        $wanted = McpInput::string($input, 'skill');

        $available = [];
        foreach (self::SKILLS as $class) {
            $skill = new $class;
            if ($skill->eligibleForRegistration()) {
                $available[$skill->frontmatter()['name']] = $skill;
            }
        }

        if ($wanted === null) {
            // No name: every skill this role may use, in one answer.
            return Response::text(implode("\n\n---\n\n", array_map(
                static fn (McpSkill $skill): string => $skill->read('SKILL.md'),
                array_values($available),
            )));
        }
        if (! isset($available[$wanted])) {
            return Response::error('Unknown skill "'.$wanted.'". Available: '.implode(', ', array_keys($available)).'.');
        }

        return Response::text($available[$wanted]->read('SKILL.md'));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'skill' => $schema->string()->description('Skill name: melding-maken, melding-bouwen, reactie-schrijven, recept-maken or wijn-toevoegen'),
        ];
    }
}
