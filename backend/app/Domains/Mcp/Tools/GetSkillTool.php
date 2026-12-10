<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Mcp\McpSkill;
use App\Domains\Mcp\Skills\BuildReportSkill;
use App\Domains\Mcp\Skills\MakeReportSkill;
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
#[Description('Geeft de tekst van een skill met werkregels: melding-maken (een melding indienen), melding-bouwen (meldingen en taken oppakken) of reactie-schrijven (hoe je een reactie schrijft). Lees de skill vóór je het werk doet als je client skills niet zelf laadt. Zonder naam krijg je alle skills die bij jouw rol horen in één keer.')]
final class GetSkillTool extends Tool
{
    /** @var list<class-string<McpSkill>> */
    private const array SKILLS = [MakeReportSkill::class, BuildReportSkill::class, WriteReplySkill::class];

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
            $name = $skill->frontmatter()['name'] ?? null;
            if (is_string($name) && $skill->eligibleForRegistration()) {
                $available[$name] = $skill;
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
            return Response::error('Onbekende skill "'.$wanted.'". Beschikbaar: '.implode(', ', array_keys($available)).'.');
        }

        return Response::text($available[$wanted]->read('SKILL.md'));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'skill' => $schema->string()->description('Naam van de skill: melding-maken, melding-bouwen of reactie-schrijven'),
        ];
    }
}
