<?php

namespace App\Domains\House;

/**
 * Turns what Home Assistant knows about its devices into the list the page shows (ADR 0080). Rooms, names and meters
 * come from Home Assistant itself; only what a device is (fridge, lamp, smoke alarm) is worked out here, from the kind
 * of its entities and from its name. A device this page has no use for is left out, and so are all its entities.
 *
 * @phpstan-type Entity array{id: string, text: string, own: string, class: string, unit: string, main: bool}
 * @phpstan-type Found array{id: string, name: string, kind: string, area: string|null, entities: array<string, string>, within?: string, control?: string}
 */
final class HouseDiscovery
{
    private const int MAX_DEVICES = 150;

    /** What an appliance is called, Dutch or English. The order matters: "koelvries" is a fridge. */
    private const array APPLIANCES = [
        'fridge' => '/koel(kast|vries)|fridge|refrigerator/',
        'freezer' => '/vries|freezer/',
        'dishwasher' => '/vaatwas|afwasmachine|dishwasher/',
        'washer' => '/wasmachine|wasdroger|\bdroger\b|\bwasher\b|washing machine|\bdryer\b/',
        'fryer' => '/frituur|fryer/',
        'oven' => '/\boven\b|magnetron|microwave/',
        'boiler' => '/boiler|water heater/',
        'server' => '/proxmox|\bserver\b|\bnas\b|\bcomputer host\b/',
    ];

    private const string OUTDOORS = '/tuin|buiten|terras|balkon|oprit|garden|outdoor|outside|patio/';

    /** Counters that start again, next to the one that keeps counting. */
    private const string RESETS = '/today|yesterday|month|week|year|vandaag|gisteren|maand|jaar|tariff|tarief/';

    /**
     * @param  array{areas: list<array<array-key, mixed>>, devices: list<array<array-key, mixed>>, entities: list<array<array-key, mixed>>, energy: array<array-key, mixed>, costs: array<array-key, mixed>}  $registry
     * @param  array<string, array{name: string, class: string, unit: string, tracked: bool}>  $traits
     * @param  array<array-key, mixed>  $extras  automations and scripts the house file names
     * @return array<string, mixed>
     */
    public static function devices(array $registry, array $traits, array $extras = []): array
    {
        $areas = [];
        foreach ($registry['areas'] as $area) {
            $areas[self::text($area, 'area_id')] = self::text($area, 'name');
        }
        $sources = self::sources($registry['energy']);
        $meters = self::consumers($registry['energy']);
        $entities = self::perDevice($registry['entities'], $traits);
        $places = [];
        $owner = [];
        foreach ($registry['entities'] as $row) {
            $owner[self::text($row, 'entity_id')] = self::text($row, 'device_id');
            $places[self::text($row, 'device_id')] ??= $areas[self::text($row, 'area_id')] ?? null;
        }

        $found = [];
        foreach ($registry['devices'] as $row) {
            $id = self::text($row, 'id');
            $own = $entities[$id] ?? [];
            if ($own === [] || preg_match('/\A[a-z0-9-]{1,36}\z/', $id) !== 1 || self::text($row, 'disabled_by') !== '') {
                continue;
            }
            $name = self::text($row, 'name_by_user') ?: self::text($row, 'name');
            $area = $areas[self::text($row, 'area_id')] ?? $places[$id] ?? null;
            foreach (self::recognise($id, $name, self::text($row, 'model'), $area, $own, $sources, $meters) as $device) {
                $found[] = $device;
            }
        }
        $found = array_slice(self::merge($found), 0, self::MAX_DEVICES);
        $ids = array_column($found, 'id');
        foreach ($found as $i => $device) {
            // Measured by a meter that is in the list too: counting both would count it twice.
            $group = $owner[$meters[$device['entities']['energy'] ?? '']['within'] ?? ''] ?? null;
            if ($group !== null && $group !== $device['id'] && in_array($group, $ids, true)) {
                $found[$i]['within'] = $group;
            }
        }
        $found = [...$found, ...self::extras($extras, $traits)];
        foreach ($found as $i => $device) {
            $rule = isset($device['entities']['state']) ? HouseControl::rule($device['kind'], $device['name']) : null;
            if ($rule !== null) {
                $found[$i]['control'] = $rule;
            }
        }

        return array_filter([
            'version' => 1,
            'energy' => self::energy($sources, $registry['costs'], $owner, $ids),
            'weather' => self::weather($traits),
            'persons' => self::persons($traits),
            'devices' => $found,
        ], static fn (mixed $part): bool => $part !== null);
    }

    /**
     * @param  list<array<array-key, mixed>>  $rows
     * @param  array<string, array{name: string, class: string, unit: string, tracked: bool}>  $traits
     * @return array<string, list<Entity>> by device id
     */
    private static function perDevice(array $rows, array $traits): array
    {
        $result = [];
        foreach ($rows as $row) {
            $id = self::text($row, 'entity_id');
            $device = self::text($row, 'device_id');
            if ($device === '' || self::text($row, 'disabled_by') !== '' || preg_match(HouseDevices::ENTITY, $id) !== 1) {
                continue;
            }
            $own = self::text($row, 'original_name');
            // The switch or lamp itself, not a setting of the device such as a child lock.
            $main = self::text($row, 'entity_category') === '' && ($own === '' || self::text($row, 'translation_key') === 'power'
                || preg_match('/\A(l|left|right|links|rechts|kanaal|channel|relay|relais|output|uitgang|switch|schakelaar|licht|light|lamp)\s*\d*\z/i', $own) === 1);
            $result[$device][] = [
                'id' => $id,
                'text' => mb_strtolower($id.' '.$own.' '.self::text($row, 'translation_key')),
                'own' => $own,
                'class' => $traits[$id]['class'] ?? '',
                'unit' => $traits[$id]['unit'] ?? '',
                'main' => $main,
            ];
        }

        return $result;
    }

    /**
     * @param  list<Entity>  $own
     * @param  array<string, string>  $sources
     * @param  array<string, array{power: string|null, within: string|null}>  $meters
     * @return list<Found>
     */
    private static function recognise(string $id, string $name, string $model, ?string $area, array $own, array $sources, array $meters): array
    {
        $lower = mb_strtolower($name);
        $device = static fn (string $kind, array $entities, string $suffix = ''): array => [
            'id' => $id.($suffix === '' ? '' : '-'.$suffix),
            'name' => self::label($name, $suffix),
            'kind' => $kind,
            'area' => $area,
            'entities' => self::known($entities),
        ];
        $has = static fn (?string $entity): bool => $entity !== null && in_array($entity, array_column($own, 'id'), true);
        $class = static fn (string $domain, string ...$classes): ?string => self::first($own, static fn (array $e): bool => str_starts_with($e['id'], $domain.'.') && in_array($e['class'], $classes, true));
        $battery = $class('sensor', 'battery');

        // The meters of the house, as chosen under Energy in Home Assistant.
        if ($has($sources['imported'] ?? null)) {
            return [$device('grid-meter', ['power' => $sources['power'] ?? null])];
        }
        if ($has($sources['solarEnergy'] ?? null)) {
            return [$device('inverter', ['power' => $sources['solarPower'] ?? null, 'energy' => $sources['solarEnergy'] ?? null])];
        }
        foreach (['gas' => 'gas-meter', 'water' => 'water-meter'] as $role => $kind) {
            if ($has($sources[$role] ?? null)) {
                return [$device($kind, ['value' => $sources[$role] ?? null])];
            }
        }

        foreach (['smoke' => 'smoke-alarm', 'carbon_monoxide' => 'co-alarm'] as $danger => $kind) {
            $alarm = $class('binary_sensor', $danger);
            if ($alarm !== null) {
                return [$device($kind, [
                    'alarm' => $alarm,
                    'battery' => $battery,
                    'batteryLow' => $class('binary_sensor', 'battery'),
                    'online' => $class('binary_sensor', 'connectivity'),
                    'fault' => self::first($own, static fn (array $e): bool => $e['class'] === 'problem' && preg_match('/fault|storing/', $e['text']) === 1),
                ])];
            }
        }
        $climate = self::first($own, static fn (array $e): bool => str_starts_with($e['id'], 'climate.'));
        if ($climate !== null) {
            return [$device('thermostat', ['state' => $climate, 'temperature' => $class('sensor', 'temperature'), 'battery' => $battery])];
        }

        $switches = self::mains($own, 'switch.');
        $energy = self::meter($own, $meters);
        $power = $energy === null ? null : ($meters[$energy]['power'] ?? null);
        $power ??= $class('sensor', 'power');
        $progress = self::first($own, static fn (array $e): bool => $e['unit'] === '%' && preg_match('/voortgang|progress/', $e['text']) === 1);
        foreach (self::APPLIANCES as $kind => $words) {
            if (preg_match($words, $lower) === 1 && ($switches !== [] || $energy !== null || $progress !== null)) {
                return [$device($kind, [
                    'state' => $switches[0] ?? null,
                    'power' => $power,
                    'energy' => $energy,
                    'progress' => $progress,
                    'finish' => self::first($own, static fn (array $e): bool => $e['class'] === 'timestamp' && preg_match('/eind|klaar|finish|end/', $e['text']) === 1),
                ])];
            }
        }

        $motion = $class('binary_sensor', 'motion', 'occupancy', 'presence');
        if ($motion !== null) {
            return [$device('motion', ['state' => $motion, 'temperature' => $class('sensor', 'temperature'), 'illuminance' => $class('sensor', 'illuminance'), 'battery' => $battery])];
        }
        $lights = self::mains($own, 'light.');
        if ($lights !== []) {
            $kind = match (true) {
                preg_match(self::OUTDOORS, mb_strtolower($area.' '.$name)) === 1 => 'outdoor-lamp',
                preg_match('/plank|tafel|bureau|nacht|staande|vloer|schemer|lees|desk|table|floor|bedside/', $lower) === 1 => 'lamp',
                default => 'ceiling-lamp',
            };

            return self::each($lights, static fn (string $entity, string $suffix): array => $device($kind, ['state' => $entity], $suffix));
        }
        if ($switches !== []) {
            $kind = $energy === null && preg_match('/schakelaar|dimmer|switch/', $lower) === 1 ? 'wall-switch' : 'plug';

            return self::each($switches, static fn (string $entity, string $suffix): array => $device($kind, ['state' => $entity, ...($suffix === '' || $suffix === '1' ? ['power' => $power, 'energy' => $energy] : [])], $suffix));
        }
        if ($battery !== null && preg_match('/afstandsbediening|remote|dimmer switch|\bbutton\b|\bknop\b/', $lower.' '.mb_strtolower($model)) === 1) {
            return [$device('remote', ['battery' => $battery])];
        }

        // Without a switch only a meter chosen under Energy counts: many a service has an energy sensor.
        return $energy === null || ! isset($meters[$energy]) ? [] : [$device('plug', ['power' => $power, 'energy' => $energy])];
    }

    /**
     * Automations and scripts are private to a house and there can be many, so the owner names the ones to show.
     *
     * @param  array<array-key, mixed>  $extras
     * @param  array<string, array{name: string, class: string, unit: string, tracked: bool}>  $traits
     * @return list<Found>
     */
    private static function extras(array $extras, array $traits): array
    {
        $found = [];
        foreach (array_slice(array_values($extras), 0, 20) as $i => $extra) {
            $entity = is_array($extra) ? self::text($extra, 'entity') : '';
            if (is_array($extra) && isset($traits[$entity]) && preg_match('/\A(automation|script)\.[a-z0-9_]{1,200}\z/', $entity, $match) === 1) {
                $found[] = ['id' => 'extra-'.($i + 1), 'name' => mb_substr(self::text($extra, 'name') ?: $traits[$entity]['name'] ?: $entity, 0, 60), 'kind' => $match[1], 'area' => null, 'entities' => ['state' => $entity]];
            }
        }

        return $found;
    }

    /**
     * One machine can be in Home Assistant twice or more: as itself and as the plug that measures it. The plug stays and
     * takes over what the machine tells about its programme.
     *
     * @param  list<Found>  $found
     * @return list<Found>
     */
    private static function merge(array $found): array
    {
        $first = [];
        foreach ($found as $i => $device) {
            $key = $device['kind'].'|'.$device['area'];
            if (isset(self::APPLIANCES[$device['kind']]) && (! isset($first[$key]) || (isset($device['entities']['energy']) && ! isset($found[$first[$key]]['entities']['energy'])))) {
                $first[$key] = $i;
            }
        }
        $gone = [];
        foreach ($found as $i => $device) {
            $into = $first[$device['kind'].'|'.$device['area']] ?? $i;
            if ($into === $i || isset($device['entities']['energy'])) {
                continue;
            }
            $programme = array_intersect_key($device['entities'], ['progress' => true, 'finish' => true]);
            // The most complete source wins; mixing two sources could combine two programmes.
            if (count($programme) > count(array_intersect_key($found[$into]['entities'], ['progress' => true, 'finish' => true]))) {
                $target = $found[$into];
                $target['entities'] = [...array_diff_key($target['entities'], ['progress' => true, 'finish' => true]), ...$programme];
                $found[$into] = $target;
            }
            $gone[$i] = true;
        }

        return array_values(array_diff_key($found, $gone));
    }

    /**
     * The first source of each kind under Energy.
     *
     * @param  array<array-key, mixed>  $prefs
     * @return array<string, string>
     */
    private static function sources(array $prefs): array
    {
        $roles = [];
        foreach (is_array($prefs['energy_sources'] ?? null) ? $prefs['energy_sources'] : [] as $source) {
            if (! is_array($source)) {
                continue;
            }
            // Before 2026 the two directions of the grid were lists of their own.
            $in = is_array($source['flow_from'] ?? null) && is_array($source['flow_from'][0] ?? null) ? $source['flow_from'][0] : $source;
            $out = is_array($source['flow_to'] ?? null) && is_array($source['flow_to'][0] ?? null) ? $source['flow_to'][0] : $source;
            $roles += array_filter(match ($source['type'] ?? null) {
                'grid' => ['power' => self::sensor($source, 'stat_rate'), 'imported' => self::sensor($in, 'stat_energy_from'), 'exported' => self::sensor($out, 'stat_energy_to'), 'importCost' => self::sensor($in, 'stat_cost'), 'exportCost' => self::sensor($out, 'stat_compensation')],
                'solar' => ['solarPower' => self::sensor($source, 'stat_rate'), 'solarEnergy' => self::sensor($source, 'stat_energy_from')],
                'gas' => ['gas' => self::sensor($source, 'stat_energy_from'), 'gasCost' => self::sensor($source, 'stat_cost')],
                'water' => ['water' => self::sensor($source, 'stat_energy_from')],
                default => [],
            }, is_string(...));
        }

        return $roles;
    }

    /**
     * @param  array<array-key, mixed>  $prefs
     * @return array<string, array{power: string|null, within: string|null}> by energy meter
     */
    private static function consumers(array $prefs): array
    {
        $meters = [];
        foreach (is_array($prefs['device_consumption'] ?? null) ? $prefs['device_consumption'] : [] as $device) {
            $meter = is_array($device) ? self::sensor($device, 'stat_consumption') : null;
            if (is_array($device) && $meter !== null) {
                $meters[$meter] = ['power' => self::sensor($device, 'stat_rate'), 'within' => self::sensor($device, 'included_in_stat')];
            }
        }

        return $meters;
    }

    /**
     * @param  array<string, string>  $sources
     * @param  array<array-key, mixed>  $costs
     * @param  array<string, string>  $owner
     * @param  list<string>  $ids
     * @return array<string, string>|null null without a meter that tells how much power the house takes
     */
    private static function energy(array $sources, array $costs, array $owner, array $ids): ?array
    {
        $meter = $owner[$sources['imported'] ?? ''] ?? null;
        if ($meter === null || ! isset($sources['power']) || ! in_array($meter, $ids, true)) {
            return null;
        }
        $inverter = $owner[$sources['solarEnergy'] ?? ''] ?? null;
        // Home Assistant keeps a cost sensor of its own for a meter with a price.
        foreach (['imported' => 'importCost', 'exported' => 'exportCost', 'gas' => 'gasCost'] as $of => $cost) {
            $made = self::sensor($costs, $sources[$of] ?? '');
            if ($made !== null) {
                $sources += [$cost => $made];
            }
        }

        return ['meter' => $meter, ...($inverter !== null && in_array($inverter, $ids, true) ? ['inverter' => $inverter] : []), ...$sources];
    }

    /**
     * @param  array<string, array{name: string, class: string, unit: string, tracked: bool}>  $traits
     * @return array<string, string>|null
     */
    private static function weather(array $traits): ?array
    {
        $weather = null;
        $outdoor = null;
        foreach ($traits as $id => $trait) {
            if (preg_match(HouseDevices::ENTITY, $id) !== 1) {
                continue;
            }
            $weather ??= str_starts_with($id, 'weather.') ? $id : null;
            $outdoor ??= str_starts_with($id, 'sensor.') && $trait['class'] === 'temperature' && preg_match('/buiten|outdoor|outside/', mb_strtolower($id.' '.$trait['name'])) === 1 ? $id : null;
        }

        return $weather === null ? null : ['entity' => $weather, ...($outdoor === null ? [] : ['outdoor' => $outdoor]), 'sun' => 'sun.sun'];
    }

    /**
     * People whose phone Home Assistant follows; an account for a tablet or a dashboard is nobody.
     *
     * @param  array<string, array{name: string, class: string, unit: string, tracked: bool}>  $traits
     * @return list<array{name: string, entity: string}>
     */
    private static function persons(array $traits): array
    {
        $persons = [];
        foreach ($traits as $id => $trait) {
            if ($trait['tracked'] && str_starts_with($id, 'person.') && preg_match(HouseDevices::ENTITY, $id) === 1) {
                $persons[] = ['name' => mb_substr(explode(' ', trim($trait['name']))[0] ?: 'Iemand', 0, 60), 'entity' => $id];
            }
        }

        return array_slice($persons, 0, 10);
    }

    /**
     * The counter that never starts again: the one chosen under Energy, else the shortest name without a period in it.
     *
     * @param  list<Entity>  $own
     * @param  array<string, array{power: string|null, within: string|null}>  $meters
     */
    private static function meter(array $own, array $meters): ?string
    {
        $chosen = self::first($own, static fn (array $e): bool => isset($meters[$e['id']]));
        $rest = array_filter($own, static fn (array $e): bool => $e['class'] === 'energy' && preg_match(self::RESETS, $e['text']) !== 1);
        usort($rest, static fn (array $a, array $b): int => strlen($a['id']) <=> strlen($b['id']));

        return $chosen ?? $rest[0]['id'] ?? null;
    }

    /**
     * @param  list<Entity>  $own
     * @return list<string>
     */
    private static function mains(array $own, string $domain): array
    {
        return array_values(array_map(static fn (array $e): string => $e['id'], array_filter($own, static fn (array $e): bool => $e['main'] && str_starts_with($e['id'], $domain))));
    }

    /**
     * @param  list<Entity>  $own
     * @param  callable(Entity): bool  $fits
     */
    private static function first(array $own, callable $fits): ?string
    {
        foreach ($own as $entity) {
            if ($fits($entity)) {
                return $entity['id'];
            }
        }

        return null;
    }

    /**
     * Only the roles that have an entity.
     *
     * @param  array<array-key, mixed>  $entities
     * @return array<string, string>
     */
    private static function known(array $entities): array
    {
        $known = [];
        foreach ($entities as $role => $entity) {
            if (is_string($entity)) {
                $known[(string) $role] = $entity;
            }
        }

        return $known;
    }

    /**
     * @param  list<string>  $entities
     * @param  callable(string, string): Found  $make
     * @return list<Found>
     */
    private static function each(array $entities, callable $make): array
    {
        return array_map(static fn (string $entity, int $i): array => $make($entity, count($entities) === 1 ? '' : (string) ($i + 1)), $entities, array_keys($entities));
    }

    private static function label(string $name, string $suffix): string
    {
        $short = trim((string) preg_replace('/\s+(stekker|smart plug|plug)\z/i', '', $name));

        return mb_substr($short === '' ? 'Apparaat' : $short, 0, 55).($suffix === '' ? '' : ' '.$suffix);
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private static function text(array $row, string $key): string
    {
        return is_string($row[$key] ?? null) ? $row[$key] : '';
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private static function sensor(array $row, string $key): ?string
    {
        $id = self::text($row, $key);

        return preg_match('/\Asensor\.[a-z0-9_]{1,200}\z/', $id) === 1 ? $id : null;
    }
}
