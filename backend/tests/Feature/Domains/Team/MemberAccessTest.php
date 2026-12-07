<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Project\Project;
use App\Domains\Project\ProjectMembers;
use App\Domains\Team\RestrictMembers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A member only sees the projects shared with them; everything else is the owner's (ADR 0026).
 */
final class MemberAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Project $shared;

    private Project $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->member()->withTwoFactor()->create(['email' => 'lid@example.com']);
        $this->shared = Project::query()->create(['name' => 'Gedeeld', 'status' => 'active']);
        $this->other = Project::query()->create(['name' => 'Privé', 'status' => 'active']);
        app(ProjectMembers::class)->sync($this->member->id, [$this->shared->id]);
    }

    public function test_member_lists_only_shared_projects(): void
    {
        $this->actingAs($this->member)->getJson('/api/projects')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->shared->id);
    }

    public function test_owner_still_lists_every_project(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create())->getJson('/api/projects')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_member_reads_and_adds_tasks_only_in_shared_projects(): void
    {
        $this->actingAs($this->member);
        $this->getJson("/api/projects/{$this->shared->id}")->assertOk();
        $this->getJson("/api/projects/{$this->shared->id}/tasks")->assertOk();
        $this->postJson("/api/projects/{$this->shared->id}/tasks", ['title' => 'Knop werkt niet'])->assertCreated();
        $this->assertDatabaseHas('audit_log', ['event' => 'tasks.created_by_member', 'user_id' => $this->member->id]);

        $this->getJson("/api/projects/{$this->other->id}")->assertNotFound();
        $this->getJson("/api/projects/{$this->other->id}/tasks")->assertNotFound();
        $this->postJson("/api/projects/{$this->other->id}/tasks", ['title' => 'x'])->assertNotFound();
    }

    public function test_member_cannot_change_projects_or_reach_other_modules(): void
    {
        $this->actingAs($this->member);
        $this->patchJson("/api/projects/{$this->shared->id}", ['name' => 'Anders'])->assertForbidden()->assertJsonPath('code', 'owner_only');
        $this->postJson('/api/projects', ['name' => 'Nieuw'])->assertForbidden();
        $this->getJson('/api/ideas')->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('role', 'member');
    }

    /**
     * Deny by default: every API route that is not on the member list answers 403 for a member, also routes added
     * by later pull requests. Allowed routes with a {project} parameter answer 404 for a project that is not shared.
     */
    public function test_every_other_api_route_is_owner_only(): void
    {
        $this->assertOnlyAllowedRoutes($this->member, RestrictMembers::ALLOWED);
    }

    public function test_every_api_route_outside_the_builder_list_is_owner_only(): void
    {
        $builder = User::factory()->builder()->withTwoFactor()->create(['email' => 'bouwer@example.com']);
        app(ProjectMembers::class)->sync($builder->id, [$this->shared->id]);

        $this->assertOnlyAllowedRoutes($builder, RestrictMembers::BUILDER_ALLOWED);
    }

    /**
     * Walks every API route as this account: a route outside the list answers 403, also routes added by later pull
     * requests. An allowed route with a {project} parameter answers 404 for a project that is not shared.
     *
     * @param  list<string>  $allowed
     */
    private function assertOnlyAllowedRoutes(User $user, array $allowed): void
    {
        $this->actingAs($user);
        $checked = 0;
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/') || ! in_array('api', $route->gatherMiddleware(), true)) {
                continue;
            }
            $method = $route->methods()[0];
            $uri = $this->fill($route, $this->other->id);
            $response = $this->json($method, '/'.$uri);
            $name = (string) $route->getName();

            if (in_array($name, $allowed, true)) {
                if (in_array('project', $route->parameterNames(), true)) {
                    $this->assertSame(404, $response->status(), "{$method} {$uri} moet 404 geven voor een niet-gedeeld project");
                }
            } else {
                $this->assertSame(403, $response->status(), "{$method} {$uri} ({$name}) moet alleen voor de eigenaar zijn");
            }
            $checked++;
        }
        $this->assertGreaterThan(20, $checked);
    }

    public function test_builder_reaches_only_its_own_account_in_the_api(): void
    {
        $builder = User::factory()->builder()->withTwoFactor()->create(['email' => 'bouwer@example.com']);
        app(ProjectMembers::class)->sync($builder->id, [$this->shared->id]);

        $this->actingAs($builder)->getJson('/api/me')->assertOk()->assertJsonPath('role', 'builder');
        $this->actingAs($builder)->getJson('/api/projects')->assertForbidden()->assertJsonPath('code', 'owner_only');
        $this->actingAs($builder)->getJson("/api/projects/{$this->shared->id}/tasks")->assertForbidden();
    }

    public function test_blocked_account_is_signed_out(): void
    {
        $this->member->forceFill(['blocked_at' => now()])->save();

        $this->actingAs($this->member)->getJson('/api/projects')->assertUnauthorized()->assertJsonPath('code', 'blocked');
    }

    private function fill(Route $route, string $projectId): string
    {
        $uri = $route->uri();
        /** @var list<string> $parameters */
        $parameters = $route->parameterNames();
        foreach ($parameters as $parameter) {
            $value = $parameter === 'project' ? $projectId : (string) Str::uuid();
            $pattern = $route->wheres[$parameter] ?? null;
            if (is_string($pattern) && preg_match('#^(?:'.$pattern.')$#', $value) !== 1) {
                $value = 'abc';
            }
            $uri = str_replace(['{'.$parameter.'}', '{'.$parameter.'?}'], $value, $uri);
        }

        return $uri;
    }
}
