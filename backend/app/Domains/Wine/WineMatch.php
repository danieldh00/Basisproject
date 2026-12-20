<?php

namespace App\Domains\Wine;

/**
 * How well a wine fits a dish (ADR 0066): a score of 0 to 100 and the traits that speak for or against it. The codes are
 * the trait names (`body`, `acidity`, `tannin`, `sweetness`, `kind`); the app turns them into plain Dutch.
 */
final readonly class WineMatch
{
    /**
     * @param  list<string>  $good  traits that fit well
     * @param  list<string>  $bad  traits that clash
     */
    public function __construct(public int $score, public array $good, public array $bad) {}

    /** @return array{score: int, good: list<string>, bad: list<string>} */
    public function toArray(): array
    {
        return ['score' => $this->score, 'good' => $this->good, 'bad' => $this->bad];
    }
}
