<?php

namespace App\Domains\Mcp\Tools\House;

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

#[Name('prepare-house-room-upload')]
#[Description('Gives a short-lived ticket to place a lifelike room file (.kamer) in the live 3D house (/huis), because the file is too large for a tool call. Send each of the parts shared, phone and desktop as its own multipart POST to the given url, with the ticket in the given header and the fields `revision` and `file`. Name the room and its level: every room has its own file, and the same name replaces that room only. The room changes only once all parts of the same revision are in; the last answer then says complete: true. The ticket works for this one revision only. Never write the ticket or the address in a repository, pull request, document or message. Place a file only when the owner asked for it. The answer also lists the rooms that are shown now.')]
final class PrepareHouseRoomUploadTool extends Tool
{
    /** Owner only: the room is part of the private house (ADR 0092, ADR 0093). */
    public function shouldRegister(): bool
    {
        return McpRoles::owner();
    }

    public function handle(Request $request, HouseRoom $room, HouseRoomTicket $tickets, McpAudit $audit): Response
    {
        $request->validate([
            'room' => ['required', 'string', 'regex:'.HouseRoom::NAME],
            'level' => ['required', 'integer', 'min:0', 'max:'.HouseRoom::MAX_LEVEL],
            'revision' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
        ]);
        $revision = $request->string('revision')->toString();
        $user = $request->user();
        if (! $user instanceof User) {
            return Response::error(__('auth.failed'));
        }
        $ticket = $tickets->issue($user, $request->string('room')->toString(), $request->integer('level'), $revision);
        $audit->record($request, 'house_room_ticket_given', []);

        return Response::json([
            'url' => url('/api/house/room-upload/{part}'),
            'parts' => HouseRoom::PARTS,
            'header' => HouseRoomTicket::HEADER,
            'ticket' => $ticket,
            'minutes' => HouseRoomTicket::MINUTES,
            'max_kilobytes_per_part' => HouseRoom::MAX_KILOBYTES,
            'current_rooms' => $room->all(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'room' => $schema->string()->description('Name of the room in lower-case letters, digits and dashes, such as "woonkamer"')->required(),
            'level' => $schema->integer()->description('Position of its level in the house file, from 0')->required(),
            'revision' => $schema->string()->description('SHA-256 of the whole .kamer file, in lower-case hex')->required(),
        ];
    }
}
