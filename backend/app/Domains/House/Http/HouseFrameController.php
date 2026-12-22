<?php

namespace App\Domains\House\Http;

use App\Domains\House\HouseConnection;
use Illuminate\Http\Response;

/**
 * Which site may embed the /huis page (ADR 0077), as the value of the frame-ancestors rule. Caddy puts it in the
 * page's Content-Security-Policy. Without a connection nobody may. The address is not a secret: every browser that
 * opens the page gets it in that header.
 */
final class HouseFrameController
{
    public const string HEADER = 'X-House-Frame-Ancestors';

    public function __invoke(): Response
    {
        $address = HouseConnection::query()->value('base_url');

        return response()->noContent()->header(self::HEADER, is_string($address) ? $address : "'none'");
    }
}
