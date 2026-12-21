<?php

namespace App\Domains\Lists\Http;

use App\Domains\Lists\AddIngredients;
use App\Domains\Lists\ListAccess;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** "Naar lijstje" from a recipe (ADR 0073): ingredients onto one list, answered at once (the data is in this database). */
final class AddIngredientsController
{
    public function __invoke(IngredientsRequest $request, string $list, ListAccess $access, AddIngredients $add): JsonResponse
    {
        $user = $request->user();
        assert($user instanceof User);
        $found = $access->find($user, $list) ?? abort(404);
        /** @var list<array{name: string, quantity?: mixed, unit?: mixed, product_id?: mixed}> $raw */
        $raw = array_values($request->validated('items'));
        $items = array_map(static fn (array $i): array => [
            'name' => trim($i['name']),
            'quantity' => isset($i['quantity']) && is_numeric($i['quantity']) ? (float) $i['quantity'] : null,
            'unit' => isset($i['unit']) && is_string($i['unit']) && trim($i['unit']) !== '' ? trim($i['unit']) : null,
            'product_id' => isset($i['product_id']) && is_string($i['product_id']) ? $i['product_id'] : null,
        ], $raw);
        $source = $request->validated('source');

        return new JsonResponse(['data' => $add->run($user, $found, $items, is_string($source) ? mb_substr($source, 0, 100) : null)]);
    }
}
