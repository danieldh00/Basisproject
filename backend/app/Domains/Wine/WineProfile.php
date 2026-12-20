<?php

namespace App\Domains\Wine;

/** The taste profile of a wine: six traits on a scale of 1 to 5, each possibly unknown (ADR 0066). */
final readonly class WineProfile
{
    public const array TRAITS = ['body', 'acidity', 'tannin', 'sweetness', 'oak', 'fruit'];

    public function __construct(
        public ?int $body,
        public ?int $acidity,
        public ?int $tannin,
        public ?int $sweetness,
        public ?int $oak,
        public ?int $fruit,
    ) {}

    public function isEmpty(): bool
    {
        return $this->body === null && $this->acidity === null && $this->tannin === null
            && $this->sweetness === null && $this->oak === null && $this->fruit === null;
    }

    public function get(string $trait): ?int
    {
        return match ($trait) {
            'body' => $this->body,
            'acidity' => $this->acidity,
            'tannin' => $this->tannin,
            'sweetness' => $this->sweetness,
            'oak' => $this->oak,
            'fruit' => $this->fruit,
            default => null,
        };
    }
}
