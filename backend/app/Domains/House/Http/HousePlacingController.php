<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseDevices;
use App\Domains\House\HousePlacing;
use Illuminate\Http\JsonResponse;

/** Saves the place of one device, stream or piece of furniture and answers with the whole layout (ADR 0081, 0102). */
final class HousePlacingController
{
    private const array STREAMS = ['grid', 'attic', 'solar', 'unmeasured'];

    /** Furniture is only known by the room files, which the server does not take apart: any plain name will do. */
    private const string FURNITURE = '/\Apiece-[a-z0-9-]{1,30}\z/';

    public function __invoke(StoreHousePlacingRequest $request, string $item): JsonResponse
    {
        abort_unless(in_array($item, self::STREAMS, true) || preg_match(self::FURNITURE, $item) === 1 || HouseDevices::current()?->has($item) === true, 404);
        $placing = $request->placing();
        if ($placing === []) {
            HousePlacing::query()->where('item', $item)->delete();
        } else {
            HousePlacing::query()->updateOrCreate(['item' => $item], ['content' => $placing]);
        }

        return new JsonResponse(['data' => (object) HousePlacing::layout()], headers: ['Cache-Control' => 'no-store, private']);
    }
}
