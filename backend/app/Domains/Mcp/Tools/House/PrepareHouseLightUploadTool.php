<?php

namespace App\Domains\Mcp\Tools\House;

use App\Domains\House\HouseLight;
use App\Domains\House\HouseRoom;
use App\Domains\House\HouseRoomTicket;
use App\Domains\Mcp\McpAudit;
use App\Domains\Mcp\McpRoles;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('prepare-house-light-upload')]
#[Description('Lets the server compute the exact light of a lifelike room in the live 3D house (/huis), so you do not have to wait for it. First place the room with approximate light (prepare-house-room-upload); then send the package (a zip with scene.blend, plan.json, masks.npz and that room.kamer) cut in parts of at most the given size. Send each part as its own multipart POST to the given url with {part} counting from 0, with the ticket in the given header and the fields `revision` and `file`; the last answer says complete: true. After that nothing is left to do: the server computes for an hour or more and places the result by itself, unless the room was changed in the meantime. The owner sees the progress in the house. A new package for the same room replaces the one before. Never write the ticket or the address in a repository, pull request, document or message. The answer also lists what the server is computing now.')]
final class PrepareHouseLightUploadTool extends Tool
{
    /** Owner only: the package holds the private house (ADR 0093, ADR 0104). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, HouseRoom $rooms, HouseLight $light, HouseRoomTicket $tickets, McpAudit $audit): Response
    {
        $request->validate([
            'room' => ['required', 'string', 'regex:'.HouseRoom::NAME],
            'base' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'revision' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'parts' => ['required', 'integer', 'min:1', 'max:'.HouseLight::MAX_PARTS],
        ]);
        $user = $request->user();
        if (! $user instanceof User) {
            return Response::error(__('auth.failed'));
        }
        if (! HouseLight::available()) {
            return Response::error(__('mcp.house_light_off'));
        }
        $base = $request->string('base')->toString();
        $shown = collect($rooms->all())->firstWhere('room', $request->string('room')->toString());
        if ($shown === null || $shown['revision'] !== $base) {
            return Response::error(__('mcp.house_light_base'));
        }
        $ticket = $tickets->issue($user, $shown['room'], $shown['level'], $request->string('revision')->toString(), ['base' => $base, 'parts' => $request->integer('parts')]);
        $audit->record($request, 'house_light_ticket_given', []);

        return Response::json([
            'url' => url('/api/house/light-upload/{part}'),
            'header' => HouseRoomTicket::HEADER,
            'ticket' => $ticket,
            'minutes' => HouseRoomTicket::MINUTES,
            'max_kilobytes_per_part' => HouseRoom::MAX_KILOBYTES,
            'package_format' => HouseLight::FORMAT,
            'computing_now' => $light->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'room' => $schema->string()->description('Name of the room, as it was placed with prepare-house-room-upload')->required(),
            'base' => $schema->string()->description('Revision of the room that is shown now and that this light is for (SHA-256 of its .kamer file)')->required(),
            'revision' => $schema->string()->description('SHA-256 of the whole package, in lower-case hex')->required(),
            'parts' => $schema->integer()->description('In how many parts the package is cut')->required(),
        ];
    }
}
