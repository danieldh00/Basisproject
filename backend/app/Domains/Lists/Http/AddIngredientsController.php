<?php

namespace App\Domains\Lists\Http;

use App\Domains\Lists\AddIngredients;
use App\Domains\Lists\Cast;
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
        $validated = $request->validated('items');
        $items = [];
        foreach (is_array($validated) ? $validated : [] as $i) {
            if (! is_array($i)) {
                continue;
            }
            $unit = is_string($i['unit'] ?? null) ? trim($i['unit']) : '';
            $items[] = [
                'name' => trim(Cast::string($i['name'] ?? '')),
                'quantity' => is_numeric($i['quantity'] ?? null) ? (float) $i['quantity'] : null,
                'unit' => $unit !== '' ? $unit : null,
                'product_id' => is_string($i['product_id'] ?? null) ? $i['product_id'] : null,
            ];
        }
        $source = $request->validated('source');

        $result = $add->run($user, $found, $items, is_string($source) ? mb_substr($source, 0, 100) : null);

        // Maps by item text: also an object in JSON when they are empty.
        return new JsonResponse(['data' => ['stores' => (object) $result['stores'], 'matches' => (object) $result['matches']] + $result]);
    }
}
