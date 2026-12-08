<?php

namespace App\Domains\Mcp;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/mcp/clients: the AI apps that may use the dashboard on the owner's behalf. DELETE /api/mcp/clients/{id}:
 * revoke one of them (after a recent password confirmation, audited). Only the owner's own grants are visible.
 */
final class ConnectedClientsController
{
    public function __construct(private readonly ConnectedClients $clients) {}

    public function index(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->clients->list(self::userId($request))]);
    }

    public function destroy(Request $request, AuditLog $audit, string $client): JsonResponse|Response
    {
        $userId = self::userId($request);
        // Revoke and audit together: a revoked grant without its audit entry cannot be audited later (a retry is a 404).
        $name = DB::transaction(function () use ($audit, $userId, $client): ?string {
            $name = $this->clients->revoke($userId, $client);
            if ($name !== null) {
                $audit->record('mcp.client_revoked', $userId, ['client' => $client, 'client_name' => mb_substr($name, 0, 100)]);
            }

            return $name;
        });
        if ($name === null) {
            return new JsonResponse(['message' => __('mcp.client_not_found'), 'code' => 'not_found'], 404);
        }

        return response()->noContent();
    }

    private static function userId(Request $request): string
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user->id;
    }
}
