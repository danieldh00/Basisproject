<?php

namespace App\Domains\House;

/**
 * The devices of the live house as Home Assistant last listed them (ADR 0079). It is also the allow-list: the dashboard
 * keeps and shows no other entity.
 */
final readonly class HouseDevices
{
    /** Kinds of entity this read-only page can use. */
    public const string ENTITY = '/\A(sensor|binary_sensor|switch|light|climate|person|weather|sun)\.[a-z0-9_]{1,200}\z/';

    /** Meters in the energy part that have statistics in Home Assistant. */
    private const array METERS = ['imported', 'exported', 'importCost', 'exportCost', 'solarEnergy', 'gas', 'gasCost', 'water'];

    /**
     * @param  array<string, mixed>  $content  made by HouseDiscovery
     */
    public function __construct(public array $content) {}

    public static function current(): ?self
    {
        $content = HouseReading::named(HouseReading::DEVICES)?->content;

        return $content === null ? null : new self($content);
    }

    /**
     * @return list<string> every entity in the list
     */
    public function entities(): array
    {
        $found = [];
        $content = $this->content;
        array_walk_recursive($content, static function (mixed $value, string|int $key) use (&$found): void {
            if ($key !== 'name' && is_string($value) && preg_match(self::ENTITY, $value) === 1) {
                $found[$value] = true;
            }
        });

        return array_keys($found);
    }

    /**
     * @return list<string> the meters behind the energy panel: the house, every measured device, and the outside temperature
     */
    public function meters(): array
    {
        $energy = self::part($this->content, 'energy');
        $found = array_map(static fn (string $role): mixed => $energy[$role] ?? null, self::METERS);
        $found[] = self::part($this->content, 'weather')['outdoor'] ?? null;
        foreach (self::part($this->content, 'devices') as $device) {
            $found[] = is_array($device) ? (self::part($device, 'entities')['energy'] ?? null) : null;
        }

        return array_values(array_unique(array_filter($found, self::isSensor(...))));
    }

    /** The sensor behind the 24-hour chart of a device, or null when it has nothing to draw. */
    public function chart(string $device): ?string
    {
        foreach (self::part($this->content, 'devices') as $item) {
            if (is_array($item) && ($item['id'] ?? null) === $device) {
                $entities = self::part($item, 'entities');
                $sensor = $entities['power'] ?? $entities['temperature'] ?? null;

                return self::isSensor($sensor) ? $sensor : null;
            }
        }

        return null;
    }

    public function weather(): ?string
    {
        $entity = self::part($this->content, 'weather')['entity'] ?? null;

        return is_string($entity) && preg_match('/\Aweather\.[a-z0-9_]+\z/', $entity) === 1 ? $entity : null;
    }

    /**
     * @phpstan-assert-if-true string $value
     */
    private static function isSensor(mixed $value): bool
    {
        return is_string($value) && preg_match('/\Asensor\.[a-z0-9_]+\z/', $value) === 1;
    }

    /**
     * @param  array<array-key, mixed>  $from
     * @return array<array-key, mixed>
     */
    private static function part(array $from, string $key): array
    {
        return is_array($from[$key] ?? null) ? $from[$key] : [];
    }
}
