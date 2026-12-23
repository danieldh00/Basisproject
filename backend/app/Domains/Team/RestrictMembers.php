<?php

namespace App\Domains\Team;

use App\Domains\Project\ProjectMembers;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deny by default for members and builders (ADR 0026): a member only reaches the routes in ALLOWED, and on a route with a
 * {project} parameter only the projects shared with them (others are a 404, as if they did not exist). Every other
 * route, also one added later, is owner-only. Runs on the whole `api` group and on the MCP routes.
 * Also signs out a blocked account.
 */
final class RestrictMembers
{
    /**
     * The MCP connector (ADR 0028): approving a connection for their own account, and /mcp itself. Each tool checks the
     * role and the projects of the user; the owner-only tools are not even listed for them.
     */
    public const array CONNECTOR = [
        'mcp',
        'oauth.pending',
        'passport.authorizations.authorize',
        'passport.authorizations.approve',
        'passport.authorizations.deny',
    ];

    /**
     * The lists module (Lijstjes, ADR 0073) for members and recipes accounts. What a person sees is decided per list in
     * ListAccess. Sharing a list (`lists.members`, `lists.sharing`, `lists.people`) stays the owner's.
     */
    public const array LISTS = [
        'lists.content',
        'lists.sync',
        'lists.order',
        'lists.settings',
        'lists.stores.store',
        'lists.stores.destroy',
        'lists.templates.store',
        'lists.templates.destroy',
        'lists.ingredients',
    ];

    /** Route names a builder may call in the SPA: only its own account. Its work goes through MCP. */
    public const array BUILDER_ALLOWED = [
        'account.me',
        'account.sessions.end-others',
        'status',
        'invitations.accept',
        ...self::CONNECTOR,
    ];

    /**
     * Route names a recipes account may call (ADR 0062, ADR 0069): its own account, the app's push, and its own recipes
     * and wine cellar (the data is private per account, see OwnedByUser) plus its own MCP connection. No archive of
     * projects, no reports.
     */
    public const array RECIPES_ALLOWED = [
        'account.me',
        'account.sessions.end-others',
        'status',
        'invitations.accept',
        'pwa.config',
        'pwa.push.show',
        'pwa.push.store',
        'pwa.push.destroy',
        'pwa.push.topics',
        'recipes.index',
        'recipes.show',
        'recipes.image',
        'recipes.store',
        'recipes.archive',
        'recipes.timers.store',
        'recipes.timers.destroy',
        'wines.index',
        'wines.taste',
        'wines.show',
        'wines.image',
        'wines.recipes',
        'wines.for-recipe',
        'wines.verdict',
        'wines.open',
        'wines.store',
        'wines.photo',
        'wines.quiz',
        'wines.quiz.save',
        ...self::LISTS,
        ...self::CONNECTOR,
    ];

    /** Route names a member may call. Keep this list short: everything else stays the owner's. */
    public const array ALLOWED = [
        'account.me',
        'account.sessions.end-others',
        'account.notifications.show',
        'account.notifications.update',
        'pwa.config',
        'pwa.push.show',
        'pwa.push.store',
        'pwa.push.destroy',
        'pwa.push.topics',
        'status',
        'projects.index',
        'projects.summaries',
        'projects.show',
        // Status monitor (ADR 0071): the monitors of the member's own projects, without address and mail addresses.
        'monitors.index',
        'tasks.index',
        'tasks.store',
        // Meldingen (ADR 0029): reading, filing, replying and choosing an option. Not reports.status (owner only).
        'reports.index',
        'reports.waiting',
        'reports.show',
        'reports.attachment',
        'reports.store',
        'reports.comment',
        'reports.attach',
        'reports.choose',
        'reports.verdict',
        'reports.approval.withdraw',
        'invitations.accept',
        ...self::LISTS,
        ...self::CONNECTOR,
    ];

    public function __construct(private readonly ProjectMembers $members) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Assumption: user() reads the session via the default guard (web, started by statefulApi before this runs).
        // A guest passes here and auth:sanctum stops them. A future route with another guard (bearer tokens) must
        // run this middleware after its own auth, or a member would pass as a "guest". /mcp does exactly that: it runs
        // after auth:api, so the default guard is already api and user() is the token's user. Keep that order.
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        if ($user->blocked_at !== null) {
            return $this->signOut($request);
        }
        if ($user->isOwner()) {
            return $next($request);
        }

        $allowed = match ($user->role) {
            UserRole::Builder => self::BUILDER_ALLOWED,
            UserRole::Recipes => self::RECIPES_ALLOWED,
            default => self::ALLOWED,
        };
        if (! $request->routeIs(...$allowed)) {
            return new JsonResponse(['message' => __('team.owner_only'), 'code' => 'owner_only'], 403);
        }

        // Fail closed: a {project} that is not a plain id (for example a bound model added later) is refused,
        // instead of silently skipping the membership check.
        $project = $request->route('project');
        if ($project !== null && (! is_string($project) || ! $this->members->isMember($user->id, $project))) {
            return new JsonResponse(['message' => __('team.not_found')], 404);
        }

        return $next($request);
    }

    private function signOut(Request $request): JsonResponse
    {
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
        }

        return new JsonResponse(['message' => __('team.blocked'), 'code' => 'blocked'], 401);
    }
}
