<?php

namespace App\Domains\House\Http;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A house file (ADR 0078). The page checks every field with its own schema before it sends and again before it draws;
 * here the outline is checked, and that the rest is nothing but short texts, booleans and numbers in metres.
 */
final class StoreHouseModelRequest extends FormRequest
{
    private const int MAX_BYTES = 512 * 1024;

    private const int MAX_DEPTH = 10;

    private const int MAX_ITEMS = 200;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'model' => ['bail', 'required', 'array:version,name,estimates,colours,levels,roof,flatRoofs,outside', function (string $attribute, mixed $value, Closure $fail): void {
                if (strlen((string) $this->getContent()) > self::MAX_BYTES || ! self::plain($value, 0)) {
                    $fail(__('house.model'));
                }
            }],
            'model.version' => ['required', 'integer', 'in:1'],
            'model.name' => ['required', 'string', 'max:60'],
            'model.levels' => ['required', 'list', 'min:1', 'max:6'],
            'model.levels.*' => ['array'],
            'model.outside' => ['required', 'array'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function house(): array
    {
        $model = [];
        foreach ($this->array('model') as $key => $value) {
            $model[(string) $key] = $value;
        }

        return $model;
    }

    private static function plain(mixed $value, int $depth): bool
    {
        if (is_array($value)) {
            if ($depth >= self::MAX_DEPTH || count($value) > self::MAX_ITEMS) {
                return false;
            }
            foreach ($value as $key => $item) {
                if ((is_string($key) && preg_match('/\A[A-Za-z0-9-]{1,40}\z/', $key) !== 1) || ! self::plain($item, $depth + 1)) {
                    return false;
                }
            }

            return true;
        }

        return match (true) {
            is_string($value) => mb_strlen($value) <= 200,
            is_int($value), is_float($value) => abs($value) <= 400,
            default => is_bool($value),
        };
    }
}
