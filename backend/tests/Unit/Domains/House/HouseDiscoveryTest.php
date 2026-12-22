<?php

namespace Tests\Unit\Domains\House;

use App\Domains\House\HouseDiscovery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Recognising devices from what Home Assistant tells about them (ADR 0080). All names here are invented. */
final class HouseDiscoveryTest extends TestCase
{
    /**
     * @param  array<string, array{string, string, string}|array{string, string, string, string}>  $entities  [device class, own name, unit, category]
     * @param  list<array{string, array<string, string>}>  $expected
     */
    #[DataProvider('devices')]
    public function test_it_recognises_a_device(string $name, array $entities, array $expected, string $area = 'Kamer'): void
    {
        $found = self::discover([[$name, $area, $entities]]);
        $this->assertSame($expected, array_map(static fn (array $d): array => [$d['kind'], $d['entities']], $found));
    }

    /**
     * @return array<string, array{0: string, 1: array<string, array{string, string, string}|array{string, string, string, string}>, 2: list<array{string, array<string, string>}>, 3?: string}>
     */
    public static function devices(): array
    {
        return [
            'measuring plug named after a fridge, without its settings and day counters' => ['Koelkast', [
                'sensor.k_energy_today' => ['energy', 'Energy today', 'kWh'], 'sensor.k_energy' => ['energy', 'Energy', 'kWh'], 'sensor.k_power' => ['power', 'Power', 'W'],
                'switch.k' => ['', '', ''], 'switch.k_led' => ['', 'Led', '', 'config'],
            ], [['fridge', ['state' => 'switch.k', 'power' => 'sensor.k_power', 'energy' => 'sensor.k_energy']]]],
            'switch with two channels' => ['Schakelaar gang', ['switch.g_l1' => ['', 'L1', ''], 'switch.g_l2' => ['', 'L2', '']], [['wall-switch', ['state' => 'switch.g_l1']], ['wall-switch', ['state' => 'switch.g_l2']]]],
            'plug' => ['Stekker in de kast', ['switch.s' => ['', '', '']], [['plug', ['state' => 'switch.s']]]],
            'lamp on a shelf' => ['Lamp op plank', ['light.a' => ['', '', '']], [['lamp', ['state' => 'light.a']]]],
            'any other lamp' => ['Dimmer', ['light.a' => ['', '', '']], [['ceiling-lamp', ['state' => 'light.a']]]],
            'lamp in the garden' => ['Lamp', ['light.a' => ['', '', '']], [['outdoor-lamp', ['state' => 'light.a']]], 'Achtertuin'],
            'smoke alarm without its end of life' => ['Melder', [
                'binary_sensor.m_end' => ['problem', 'End of life', ''], 'binary_sensor.m_fault' => ['problem', 'Smoke fault', ''], 'binary_sensor.m_smoke' => ['smoke', 'Smoke', ''], 'binary_sensor.m_bat' => ['battery', 'Battery', ''],
            ], [['smoke-alarm', ['alarm' => 'binary_sensor.m_smoke', 'batteryLow' => 'binary_sensor.m_bat', 'fault' => 'binary_sensor.m_fault']]]],
            'motion sensor' => ['Sensor', ['binary_sensor.o' => ['occupancy', '', ''], 'sensor.t' => ['temperature', '', '°C']], [['motion', ['state' => 'binary_sensor.o', 'temperature' => 'sensor.t']]]],
            'thermostat' => ['Verwarming', ['climate.c' => ['', '', '']], [['thermostat', ['state' => 'climate.c']]]],
            'remote control' => ['Afstandsbediening', ['sensor.b' => ['battery', 'Battery', '%', 'diagnostic']], [['remote', ['battery' => 'sensor.b']]]],
            'bridge that can let devices join' => ['Bridge', ['switch.join' => ['', 'Permit join', '']], []],
            'service with an energy sensor' => ['Totaal', ['sensor.t_energy' => ['energy', 'Total', 'kWh'], 'sensor.t_power' => ['power', 'Power', 'W']], []],
            'phone' => ['Telefoon', ['sensor.b' => ['battery', 'Battery', '%']], []],
            'lock' => ['Voordeur', ['lock.d' => ['', '', '']], []],
        ];
    }

    public function test_a_machine_and_its_plug_become_one(): void
    {
        $found = self::discover([
            ['Merk Washer', 'Bijkeuken', ['sensor.a_progress' => ['', 'Progress', '%'], 'light.a_ring' => ['', 'Ring', '']]],
            ['Wasmachine', 'Bijkeuken', ['sensor.b_voortgang' => ['', 'Voortgang', '%'], 'sensor.b_eindtijd' => ['timestamp', 'Eindtijd', '']]],
            ['Wasmachine stekker', 'Bijkeuken', ['switch.w' => ['', '', ''], 'sensor.w_energy' => ['energy', 'Energy', 'kWh']]],
            ['Wasmachine', 'Zolder', ['switch.z' => ['', '', '']]],
        ]);
        $this->assertCount(2, $found);
        $this->assertSame('Wasmachine', $found[0]['name']);
        $this->assertSame(['state' => 'switch.w', 'energy' => 'sensor.w_energy', 'progress' => 'sensor.b_voortgang', 'finish' => 'sensor.b_eindtijd'], $found[0]['entities']);
    }

    public function test_only_named_automations_that_exist_are_listed_and_only_some_devices_get_a_control(): void
    {
        $trait = static fn (string $name): array => ['name' => $name, 'class' => '', 'unit' => '', 'tracked' => false];
        $list = HouseDiscovery::devices(['areas' => [], 'devices' => [['id' => 'a1', 'name' => 'Koelkast'], ['id' => 'a2', 'name' => 'Leeslamp']], 'entities' => [
            ['entity_id' => 'switch.k', 'device_id' => 'a1'], ['entity_id' => 'light.l', 'device_id' => 'a2'],
        ], 'energy' => [], 'costs' => []], ['switch.k' => $trait(''), 'light.l' => $trait(''), 'automation.leak' => $trait('Lekkage'), 'automation.other' => $trait('Andere')], [
            ['entity' => 'automation.leak'], ['entity' => 'automation.gone', 'name' => 'Weg'], ['entity' => 'lock.door', 'name' => 'Deur'],
        ]);
        $this->assertSame([
            ['id' => 'a1', 'name' => 'Koelkast', 'kind' => 'fridge', 'area' => null, 'entities' => ['state' => 'switch.k']],
            ['id' => 'a2', 'name' => 'Leeslamp', 'kind' => 'lamp', 'area' => null, 'entities' => ['state' => 'light.l'], 'control' => 'direct'],
            ['id' => 'extra-1', 'name' => 'Lekkage', 'kind' => 'automation', 'area' => null, 'entities' => ['state' => 'automation.leak'], 'control' => 'confirm'],
        ], $list['devices']);
    }

    public function test_a_meter_inside_another_meter_is_marked(): void
    {
        $found = self::discover([
            ['Groep keuken', 'Keuken', ['switch.g' => ['', '', ''], 'sensor.g_energy' => ['energy', 'Energy', 'kWh']]],
            ['Oven', 'Keuken', ['switch.o' => ['', '', ''], 'sensor.o_energy' => ['energy', 'Energy', 'kWh']]],
        ], ['device_consumption' => [['stat_consumption' => 'sensor.g_energy'], ['stat_consumption' => 'sensor.o_energy', 'included_in_stat' => 'sensor.g_energy']]]);
        $this->assertArrayNotHasKey('within', $found[0]);
        $this->assertSame($found[0]['id'], $found[1]['within'] ?? null);
    }

    /**
     * @param  list<array{string, string, array<string, array{0: string, 1: string, 2: string, 3?: string}>}>  $devices
     * @param  array<string, mixed>  $energy
     * @return list<array{id: string, name: string, kind: string, area: string|null, entities: array<string, string>, within?: string}>
     */
    private static function discover(array $devices, array $energy = []): array
    {
        $registry = ['areas' => [], 'devices' => [], 'entities' => [], 'energy' => $energy, 'costs' => []];
        $traits = [];
        foreach ($devices as $i => [$name, $area, $entities]) {
            $registry['areas'][] = ['area_id' => "area{$i}", 'name' => $area];
            $registry['devices'][] = ['id' => "device{$i}", 'name' => $name, 'area_id' => "area{$i}"];
            foreach ($entities as $id => $entity) {
                $registry['entities'][] = ['entity_id' => $id, 'device_id' => "device{$i}", 'original_name' => $entity[1], 'entity_category' => $entity[3] ?? null];
                $traits[$id] = ['name' => '', 'class' => $entity[0], 'unit' => $entity[2], 'tracked' => false];
            }
        }
        /** @var list<array{id: string, name: string, kind: string, area: string|null, entities: array<string, string>, within?: string}> $found */
        $found = HouseDiscovery::devices($registry, $traits)['devices'];

        return $found;
    }
}
