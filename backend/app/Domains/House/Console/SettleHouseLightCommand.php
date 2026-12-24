<?php

namespace App\Domains\House\Console;

use App\Domains\House\HouseLight;
use Illuminate\Console\Command;

/** Places the light that the container `light` has finished (ADR 0103). */
final class SettleHouseLightCommand extends Command
{
    protected $signature = 'house:settle-light';

    protected $description = 'Place computed light in the 3D house and clear away old work';

    public function handle(HouseLight $light): int
    {
        $light->settle();

        return self::SUCCESS;
    }
}
