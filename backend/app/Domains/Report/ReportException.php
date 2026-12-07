<?php

namespace App\Domains\Report;

use RuntimeException;

/**
 * A rule of the report workflow refused the change (ADR 0028). `key` points to a text in lang/nl/reports.php that tells
 * the caller what to do instead; nothing was written.
 */
final class ReportException extends RuntimeException
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public function __construct(public readonly string $key, public readonly array $replace = [])
    {
        parent::__construct($key);
    }

    public function text(): string
    {
        $text = __('reports.'.$this->key, $this->replace);

        return is_string($text) ? $text : $this->key;
    }
}
