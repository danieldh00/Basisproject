<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpInput;
use App\Domains\Mcp\McpRoles;
use App\Domains\Monitor\Http\MonitorResource;
use App\Domains\Monitor\Monitor;
use App\Domains\Project\ProjectWork;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Name('list-monitors')]
#[Description('Status monitor: every monitored application with state (up, degraded, down, unknown), since when, last error, latency, version, uptime over 24 hours and 7 days, certificate expiry and mute (maintenance) end. Optional project filter. Read only; monitors and tokens are managed in the dashboard.')]
final class ListMonitorsTool extends Tool
{
    /** Owner only: the monitor addresses and checks are the owner's (ADR 0071). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, ProjectWork $work): Response|ResponseFactory
    {
        $input = $request->validate(['project' => ['sometimes', 'nullable', 'string', 'max:64']]);
        $query = Monitor::query()->select(Monitor::COLUMNS)->orderBy('name')->limit(Monitor::MAX);
        $name = McpInput::string($input, 'project');
        if ($name !== null) {
            $projectId = ProjectWork::resolve($name);
            if ($projectId === null) {
                return Response::error(__('mcp.project_not_found'));
            }
            $query->where('project_id', $projectId);
        }
        $monitors = MonitorResource::collection(array_values($query->get()->all()), true, $work);

        return Response::structured([
            'monitors' => $monitors,
            'worst_state' => self::worst($monitors),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $monitors
     */
    private static function worst(array $monitors): ?string
    {
        // One that is switched off says nothing about how things are.
        $states = array_column(array_filter($monitors, static fn (array $monitor): bool => $monitor['enabled'] !== false), 'state');
        if ($states === []) {
            return null;
        }
        foreach (['down', 'degraded', 'unknown'] as $state) {
            if (in_array($state, $states, true)) {
                return $state;
            }
        }

        return 'up';
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Project name (e.g. "AquaTech"), project code (PRJ-0003) or id; leave out for all monitors'),
        ];
    }
}
