<?php

namespace App\Domains\Mcp\BuilderTokens\Http;

use App\Domains\Mcp\BuilderTokens\BuilderTokens;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Builder tokens under Instellingen → Koppelingen (ADR 0034), owner only (RestrictMembers lists none of these routes
 * for members or builders). Creating and revoking need a recent password confirmation. The plain token is in the
 * answer to POST only, together with the MCP address, so the screen can show a ready-to-copy configuration once.
 */
final class BuilderTokenController
{
    public function __construct(private readonly BuilderTokens $tokens) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(['data' => $this->tokens->list()]);
    }

    public function store(StoreBuilderTokenRequest $request): JsonResponse
    {
        /** @var array{user_id: string, name: string, expires_at?: string|null} $input */
        $input = $request->validated();
        $builder = User::query()->findOrFail($input['user_id']);
        // A date means "valid through that day", in Dutch time; stored in UTC.
        $expiresAt = isset($input['expires_at'])
            ? CarbonImmutable::parse($input['expires_at'], 'Europe/Amsterdam')->endOfDay()->utc()
            : null;

        $created = $this->tokens->create($builder, $input['name'], $expiresAt, self::owner($request));
        if ($created === null) {
            return new JsonResponse(['message' => __('mcp.builder_token_limit'), 'code' => 'limit'], 409);
        }

        return new JsonResponse([
            'data' => BuilderTokens::present($created['token'], $builder->name, CarbonImmutable::now()),
            'token' => $created['plain'],
            'mcp_url' => url('/mcp'),
        ], 201);
    }

    public function destroy(Request $request, string $token): JsonResponse|Response
    {
        if (! $this->tokens->revoke($token, self::owner($request))) {
            return new JsonResponse(['message' => __('mcp.builder_token_not_found'), 'code' => 'not_found'], 404);
        }

        return response()->noContent();
    }

    private static function owner(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
