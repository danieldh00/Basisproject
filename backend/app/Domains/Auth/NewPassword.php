<?php

namespace App\Domains\Auth;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

/**
 * The rule for every new password: 12 to 72 characters (bcrypt reads no more) and not one that everybody tries first
 * (ADR 0108). The list is part of the app, because the app container has no way to the internet.
 */
final class NewPassword implements ValidationRule
{
    /** With only digits and symbols around it, such a word is a first guess too, for example "Welkom123456!". */
    private const array WORDS = ['wachtwoord', 'welkom', 'geheim', 'inloggen', 'dashboard', 'password', 'welcome', 'qwerty', 'admin', 'administrator', 'letmein'];

    /**
     * @return list<mixed>
     */
    public static function rules(): array
    {
        return ['required', 'string', Password::min(12)->max(72), new self];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::isCommon($value)) {
            $fail('validation.common_password')->translate();
        }
    }

    private static function isCommon(string $password): bool
    {
        $lower = mb_strtolower($password);
        if (in_array(preg_replace('/[^\p{L}]+/u', '', $lower), self::WORDS, true)) {
            return true;
        }

        return str_contains((string) file_get_contents(__DIR__.'/common-passwords.txt'), "\n".$lower."\n");
    }
}
