<?php

namespace Tests\Unit\Domains\House;

use App\Domains\House\HouseControl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Which devices get a button (ADR 0081). A mistake here can switch off a freezer or this server. */
final class HouseControlTest extends TestCase
{
    #[DataProvider('devices')]
    public function test_the_rule_per_device(string $kind, string $name, ?string $rule): void
    {
        $this->assertSame($rule, HouseControl::rule($kind, $name));
    }

    /**
     * @return array<string, array{string, string, string|null}>
     */
    public static function devices(): array
    {
        return [
            'lamp' => ['lamp', 'Leeslamp', 'direct'],
            'thermostat' => ['thermostat', 'Woonkamer', 'direct'],
            'plug' => ['plug', 'Kerstboom', 'direct'],
            'hot plug' => ['plug', 'Straalkachel', 'confirm'],
            'plug of the network' => ['plug', 'Router', null],
            'fryer' => ['fryer', 'Frituurpan', 'confirm'],
            'automation' => ['automation', 'Lekkage', 'confirm'],
            'freezer' => ['freezer', 'Diepvries', null],
            'oven' => ['oven', 'Oven', null],
            'boiler' => ['boiler', 'Boiler', null],
            'server' => ['server', 'Server', null],
            'smoke alarm' => ['smoke-alarm', 'Rookmelder', null],
        ];
    }

    public function test_a_lamp_may_round_what_it_was_told(): void
    {
        $plan = HouseControl::plan('light.x', ['supported_color_modes' => ['color_temp', 'hs']], 'brightness', 50);
        $this->assertNotNull($plan);
        $this->assertTrue(HouseControl::reached($plan['expect'], ['state' => 'on', 'attributes' => ['brightness' => 127]]));
        $this->assertFalse(HouseControl::reached($plan['expect'], ['state' => 'on', 'attributes' => ['brightness' => 90]]));
        $this->assertFalse(HouseControl::reached($plan['expect'], ['state' => 'off', 'attributes' => []]));
        $colour = HouseControl::plan('light.x', ['supported_color_modes' => ['hs']], 'colour', [255, 120, 0]);
        $this->assertNotNull($colour);
        $this->assertTrue(HouseControl::reached($colour['expect'], ['state' => 'on', 'attributes' => ['rgb_color' => [255, 131, 8]]]));
        $this->assertFalse(HouseControl::reached($colour['expect'], ['state' => 'on', 'attributes' => ['rgb_color' => [0, 0, 255]]]));
        $this->assertNull(HouseControl::plan('light.x', ['supported_color_modes' => ['onoff']], 'brightness', 50));
    }
}
