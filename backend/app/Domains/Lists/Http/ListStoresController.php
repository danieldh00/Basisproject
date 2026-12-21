<?php

namespace App\Domains\Lists\Http;

use App\Domains\Lists\Cast;
use App\Domains\Lists\ListAccess;
use App\Domains\Lists\ListSnapshot;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shops and templates of a list (ADR 0073). They need a connection, like in the add-on; items keep their shop label when
 * a shop is removed. Every answer is the new snapshot.
 */
final class ListStoresController
{
    public function __construct(private readonly ListAccess $access, private readonly ListSnapshot $snapshot) {}

    public function storeShop(ListStoreRequest $request, string $list): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->access->find($user, $list) ?? abort(404);
        $name = trim(Cast::string($request->validated('name')));
        // Case-insensitive unique: "slager" and "Slager" are one shop.
        if (! DB::table('list_stores')->where('list_id', $found->id)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            DB::table('list_stores')->insert(['id' => (string) Str::uuid7(), 'list_id' => $found->id, 'name' => $name, 'position' => Cast::int(DB::table('list_stores')->where('list_id', $found->id)->max('position')) + 1, 'created_at' => now()]);
        }

        return new JsonResponse(['data' => $this->snapshot->build($user)], 201);
    }

    public function destroyShop(Request $request, string $list, string $store): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->access->find($user, $list) ?? abort(404);
        DB::table('list_stores')->where('list_id', $found->id)->where('id', $store)->delete();

        return new JsonResponse(['data' => $this->snapshot->build($user)]);
    }

    public function storeTemplate(ListTemplateRequest $request, string $list): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->access->find($user, $list) ?? abort(404);
        /** @var list<string> $items */
        $items = $request->validated('items');
        DB::transaction(function () use ($found, $request, $items): void {
            $id = (string) Str::uuid7();
            DB::table('list_templates')->insert(['id' => $id, 'list_id' => $found->id, 'name' => trim(Cast::string($request->validated('name'))), 'created_at' => now()]);
            $rows = [];
            foreach ($items as $position => $name) {
                $rows[] = ['template_id' => $id, 'position' => $position, 'name' => trim($name)];
            }
            DB::table('list_template_items')->insert($rows);
        });

        return new JsonResponse(['data' => $this->snapshot->build($user)], 201);
    }

    public function destroyTemplate(Request $request, string $list, string $template): JsonResponse
    {
        $user = $this->user($request);
        $found = $this->access->find($user, $list) ?? abort(404);
        DB::table('list_templates')->where('list_id', $found->id)->where('id', $template)->delete();

        return new JsonResponse(['data' => $this->snapshot->build($user)]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
