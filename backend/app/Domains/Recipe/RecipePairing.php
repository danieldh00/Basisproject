<?php

namespace App\Domains\Recipe;

/**
 * What a dish asks of a wine (ADR 0066), filled by Claude per recipe: how rich it is, how acidic, how spicy, how sweet,
 * and the main kind of food. The wine domain matches wines on it.
 */
final readonly class RecipePairing
{
    /** @var list<string> */
    public const array PROTEINS = ['red_meat', 'white_meat', 'fish', 'shellfish', 'vegetarian', 'cheese', 'dessert', 'other'];

    public function __construct(
        public int $richness,
        public int $acidity,
        public int $spice,
        public int $sweetness,
        public string $protein,
        public ?string $hint,
    ) {}

    /** @param array<mixed>|null $data */
    public static function fromArray(?array $data): ?self
    {
        if ($data === null) {
            return null;
        }
        $number = static fn (mixed $value, int $default): int => is_int($value) ? $value : (is_numeric($value) ? (int) $value : $default);
        $protein = isset($data['protein']) && is_string($data['protein']) && in_array($data['protein'], self::PROTEINS, true) ? $data['protein'] : 'other';

        return new self(
            $number($data['richness'] ?? null, 3),
            $number($data['acidity'] ?? null, 3),
            $number($data['spice'] ?? null, 0),
            $number($data['sweetness'] ?? null, 1),
            $protein,
            isset($data['hint']) && is_string($data['hint']) ? $data['hint'] : null,
        );
    }

    /** @return array<string, int|string|null> */
    public function toArray(): array
    {
        return ['richness' => $this->richness, 'acidity' => $this->acidity, 'spice' => $this->spice, 'sweetness' => $this->sweetness, 'protein' => $this->protein, 'hint' => $this->hint];
    }
}
