<?php

namespace App\Domains\Mcp\Tools\House;

use App\Domains\House\HouseFile;
use App\Domains\House\HouseFileSchema;
use App\Domains\House\HousePath;
use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpRoles;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Validator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('update-house-file')]
#[Description('Changes parts of the private house file behind the live 3D house (/huis). Read the part first with get-house-file and keep the shape of its neighbours. Every value is checked with the rules of the page; one wrong material, shape or number and nothing is saved. A field that the page does not know is saved but does nothing: the answer names those under `ignored`. All changes are saved together or not at all, in the given order. The answer holds the old values, so a change can be put back. Change only what the owner asked for. Places of devices and their power lines are dragged by the owner in the house itself; `routes` holds only a course that is known, such as the solar cable.')]
final class UpdateHouseFileTool extends Tool
{
    private const int MAX_CHANGES = 100;

    /** Owner only: the layout of the house is private (ADR 0078, ADR 0081). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, HouseFile $file, McpAudit $audit): Response
    {
        $input = $request->validate([
            'changes' => ['required', 'list', 'min:1', 'max:'.self::MAX_CHANGES],
            'changes.*' => ['required', 'array:path,json,remove'],
            'changes.*.path' => ['required', 'string', 'max:200', 'regex:/\A[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\z/'],
            'changes.*.json' => ['required_without:changes.*.remove', 'string', 'json', 'max:200000'],
            'changes.*.remove' => ['sometimes', 'accepted'],
        ]);
        $changes = is_array($input['changes']) ? array_values($input['changes']) : [];

        // Reading and writing are one step: a change by someone else in between would be lost otherwise.
        return $file->exclusively(fn (): Response => $this->change($request, $file, $audit, $changes));
    }

    /**
     * @param  list<mixed>  $changes
     */
    private function change(Request $request, HouseFile $file, McpAudit $audit, array $changes): Response
    {
        $house = $file->current();
        if ($house === null) {
            return Response::error(__('mcp.house_missing'));
        }

        $content = $house->content;
        $before = [];
        foreach ($changes as $change) {
            $path = is_array($change) && is_string($change['path'] ?? null) ? $change['path'] : '';
            $json = is_array($change) && is_string($change['json'] ?? null) ? $change['json'] : null;
            $old = HousePath::read($content, $path);
            $changed = $json === null ? HousePath::remove($content, $path) : HousePath::set($content, $path, json_decode($json, true));
            if ($changed === null) {
                return Response::error(__('mcp.house_path', ['path' => $path]));
            }
            $content = $changed;
            $before[] = $old['found'] ? ['path' => $path, 'old' => $old['value']] : ['path' => $path, 'new' => true];
        }

        $check = Validator::make(['model' => $content], HouseFile::rules());
        if ($check->fails()) {
            return Response::error(__('mcp.house_invalid', ['reason' => $check->errors()->first()]));
        }
        // The page draws nothing at all of a file it cannot read, so that is never saved.
        ['problems' => $problems, 'unknown' => $unknown] = HouseFileSchema::check($content);
        if ($problems !== []) {
            return Response::error(__('mcp.house_invalid', ['reason' => implode('; ', $problems)]));
        }
        $file->replace(self::named($content));
        $audit->record($request, 'house_file_updated', ['changes' => count($before)]);

        return Response::json(['saved' => true, 'before' => $before, ...($unknown === [] ? [] : ['ignored' => $unknown])]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'changes' => $schema->array()->min(1)->max(self::MAX_CHANGES)->items($schema->object([
                'path' => $schema->string()->max(200)->description('Part to change: keys and list positions (from 0) with dots, such as "levels.0.height". The position right after the last item of a list adds an item.')->required(),
                'json' => $schema->string()->description('The new value as JSON text, such as 2.5, "Hal" or {"at":[1,2]}'),
                'remove' => $schema->boolean()->description('true: take this part out instead; later items of a list move up'),
            ]))->required(),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $content
     * @return array<string, mixed>
     */
    private static function named(array $content): array
    {
        $named = [];
        foreach ($content as $key => $value) {
            $named[(string) $key] = $value;
        }

        return $named;
    }
}
