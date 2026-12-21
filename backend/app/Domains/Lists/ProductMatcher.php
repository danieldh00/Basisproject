<?php

namespace App\Domains\Lists;

/**
 * Finds the catalogue product that belongs to a name and picks a default shop (ported from the Lijstjes add-on,
 * ADR 0073). Recipes send other names than you type ("Kastanjechampignons" against "Champignons"), so names are compared
 * after normalising: lowercase, no accents, amounts, units or filler adjectives, singular equal to plural.
 *
 * Order (match), per step only an unambiguous result: exact name, exact alias, core word. Several candidates in one
 * step means no match (doubt).
 */
final class ProductMatcher
{
    /** Default shop per category when no product matches; looked up case-insensitively in the shops of the list. */
    public const array DEFAULT_STORES = ['poultry' => 'Saleh', 'meat' => 'Slager', 'other' => 'Nettorama'];

    private const int SUFFIX_MIN = 4;

    private const string VOWELS = 'aeiou';

    private const array FILLER = [
        'vers', 'verse', 'versgemalen', 'stevig', 'stevige', 'droog', 'droge', 'koud', 'koude', 'fijn', 'fijne', 'grof', 'grove',
        'groot', 'grote', 'klein', 'kleine', 'gedroogd', 'gedroogde', 'biologisch', 'biologische', 'bio', 'plat', 'platte',
        'gezouten', 'ongezouten', 'bevroren', 'diepvries', 'vastkokend', 'vastkokende', 'kruimig', 'kruimige', 'extra', 'vierge',
        'oid', 'ofzo', 'ca', 'circa', 'half', 'halve', 'heel', 'hele', 'gesneden', 'goede',
    ];

    private const array UNITS = [
        'g', 'gr', 'gram', 'kg', 'kilo', 'ml', 'cl', 'dl', 'l', 'liter', 'el', 'tl', 'stuk', 'stuks', 'st', 'plakje', 'plakjes',
        'teen', 'tenen', 'takje', 'takjes', 'snufje', 'blik', 'blikje', 'blikjes', 'pak', 'pakje', 'zak', 'zakje', 'bos', 'bosje',
        'fles', 'flessen',
    ];

    private const array POULTRY = ['kip', 'kippen', 'kalkoen', 'eend', 'kwartel', 'gevogelte', 'haan', 'parelhoen', 'duif'];

    private const array MEAT = [
        'rund', 'runder', 'rundvlees', 'varken', 'varkens', 'spek', 'bacon', 'worst', 'gehakt', 'schouder', 'ribben', 'spareribs',
        'biefstuk', 'bavette', 'entrecote', 'ossenhaas', 'ossenstaart', 'sucade', 'sukade', 'riblap', 'riblappen', 'braadlap',
        'braadlappen', 'procureur', 'picanha', 'hamburger', 'burger', 'lam', 'lams', 'kalf', 'kalfs', 'vlees', 'ham', 'karbonade',
        'schenkel', 'schenkels', 'gehaktbal', 'tartaar',
    ];

    /** A meat word in the name, but plain supermarket stock. */
    private const array NOT_MEAT = ['bouillon', 'fond', 'kruid', 'saus', 'blokje', 'poeder', 'jus'];

    /**
     * @param  list<array{id: string, name: string, aliases: list<string>}>  $products
     * @return array{product: array{id: string, name: string, aliases: list<string>}|null, how: string} how: name|alias|core|ambiguous|none
     */
    public function match(string $name, array $products): array
    {
        $tokens = self::tokens($name);
        if ($tokens === []) {
            return ['product' => null, 'how' => 'none'];
        }
        $prepared = [];
        foreach ($products as $p) {
            $aliases = [];
            foreach ($p['aliases'] as $alias) {
                $aliasTokens = self::tokens($alias);
                if ($aliasTokens !== []) {
                    $aliases[] = $aliasTokens;
                }
            }
            $prepared[] = ['product' => $p, 'name' => self::tokens($p['name']), 'aliases' => $aliases];
        }

        foreach (['name', 'alias', 'core'] as $how) {
            $hits = [];
            foreach ($prepared as $entry) {
                if (self::stepMatches($how, $tokens, $entry['name'], $entry['aliases'])) {
                    $hits[] = $entry['product'];
                }
            }
            if (count($hits) === 1) {
                return ['product' => $hits[0], 'how' => $how];
            }
            if (count($hits) > 1) {
                return ['product' => null, 'how' => 'ambiguous'];
            }
        }

        return ['product' => null, 'how' => 'none'];
    }

    /**
     * @param  list<string>  $tokens
     * @param  list<string>  $name
     * @param  list<list<string>>  $aliases
     */
    private static function stepMatches(string $how, array $tokens, array $name, array $aliases): bool
    {
        return match ($how) {
            'name' => self::sameTokens($tokens, $name),
            'alias' => array_any($aliases, static fn (array $a): bool => self::sameTokens($tokens, $a)),
            default => self::headMatch($tokens, $name) || array_any($aliases, static fn (array $a): bool => self::headMatch($tokens, $a)),
        };
    }

    /** The same product under a different spelling ("kwark?" and "Kwark")? */
    public static function sameProduct(string $a, string $b): bool
    {
        return self::sameTokens(self::tokens($a), self::tokens($b));
    }

    /** Stable key for the catalogue: the normalised tokens joined. */
    public static function key(string $name): string
    {
        return mb_substr(implode(' ', self::tokens($name)), 0, 120);
    }

    /** 'poultry' | 'meat' | 'other' */
    public static function category(string $name): string
    {
        $tokens = self::tokens($name);
        if (self::hasWord($tokens, self::POULTRY)) {
            return 'poultry';
        }

        return self::hasWord($tokens, self::MEAT) ? 'meat' : 'other';
    }

    /**
     * Default shop for a name without a product, spelled as on the list; null when that shop is not on the list.
     *
     * @param  list<string>  $storeNames
     */
    public static function defaultStore(string $name, array $storeNames): ?string
    {
        return self::resolveStore(self::DEFAULT_STORES[self::category($name)], $storeNames);
    }

    /**
     * @param  list<string>  $storeNames
     */
    public static function resolveStore(?string $wanted, array $storeNames): ?string
    {
        if ($wanted === null || trim($wanted) === '') {
            return null;
        }
        $target = mb_strtolower(trim($wanted));
        foreach ($storeNames as $name) {
            if (mb_strtolower(trim($name)) === $target) {
                return $name;
            }
        }

        return null;
    }

    /**
     * "Stevige droge rode wijn (300 ml)" -> ["rode", "wijn"].
     *
     * @return list<string>
     */
    public static function tokens(string $name): array
    {
        $text = mb_strtolower($name);
        $normalized = \Normalizer::normalize($text, \Normalizer::FORM_D);
        $text = (string) preg_replace('/\p{Mn}/u', '', is_string($normalized) ? $normalized : $text);
        $text = (string) preg_replace('/\([^()]*\)/u', ' ', $text);
        $parts = preg_split('/\s+of\s+/u', $text);
        $text = is_array($parts) ? ($parts[0] ?? '') : $text;
        $text = (string) preg_replace("/[^\p{L}\p{N}'\s]/u", ' ', $text);
        $tokens = [];
        foreach (preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $raw) {
            $token = trim($raw, "'");
            if ($token === '' || preg_match('/^[\d.,\/]+$/', $token) === 1 || in_array($token, self::UNITS, true)) {
                continue;
            }
            $tokens[] = $token;
        }
        $withoutFiller = array_values(array_filter($tokens, static fn (string $t): bool => ! in_array($t, self::FILLER, true)));

        return $withoutFiller !== [] ? $withoutFiller : $tokens;
    }

    /**
     * Every form a word occurs in: tomaten -> tomaat, peren -> peer, uien -> ui, paprika's -> paprika, kippen -> kip.
     *
     * @return list<string>
     */
    private static function forms(string $word): array
    {
        $forms = [$word];
        $length = mb_strlen($word);
        if (str_ends_with($word, "'s")) {
            $forms[] = mb_substr($word, 0, -2);
        }
        if (str_ends_with($word, 's') && $length > 3) {
            $forms[] = mb_substr($word, 0, -1);
        }
        if (str_ends_with($word, 'eren') && $length > 5) {
            $forms[] = mb_substr($word, 0, -4);
        }
        if (str_ends_with($word, 'en') && $length >= 4) {
            $stem = mb_substr($word, 0, -2);
            $forms[] = $stem;
            $a = mb_substr($stem, -1);
            $b = mb_substr($stem, -2, 1);
            $c = mb_substr($stem, -3, 1);
            if ($a === $b && ! str_contains(self::VOWELS, $a)) {
                $forms[] = mb_substr($stem, 0, -1);
            }
            if ($b !== '' && ! str_contains(self::VOWELS, $a) && str_contains(self::VOWELS, $b) && $c !== '' && ! str_contains(self::VOWELS, $c)) {
                $forms[] = mb_substr($stem, 0, -1).$b.$a;
            }
        }

        return array_values(array_unique($forms));
    }

    private static function sameWord(string $a, string $b): bool
    {
        return array_intersect(self::forms($a), self::forms($b)) !== [];
    }

    /** "kastanjechampignons" is a kind of "champignons": one is the tail of the other (Dutch compounds end in the core word). */
    private static function sameHead(string $a, string $b): bool
    {
        if (self::sameWord($a, $b)) {
            return true;
        }
        foreach (self::forms($a) as $x) {
            foreach (self::forms($b) as $y) {
                $lx = mb_strlen($x);
                $ly = mb_strlen($y);
                if (($ly >= self::SUFFIX_MIN && $lx > $ly && str_ends_with($x, $y)) || ($lx >= self::SUFFIX_MIN && $ly > $lx && str_ends_with($y, $x))) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private static function sameTokens(array $a, array $b): bool
    {
        if ($a === [] || count($a) !== count($b)) {
            return false;
        }
        foreach ($a as $i => $token) {
            if (! self::sameWord($token, $b[$i])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Core word equal (or a compound of it) and the other words of the shortest name are in the longest: "rode wijn" ~ "wijn",
     * but not "rode peper" ~ "zwarte peper" and not "rode wijnazijn" ~ "rode wijn".
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private static function headMatch(array $a, array $b): bool
    {
        if ($a === [] || $b === [] || ! self::sameHead($a[count($a) - 1], $b[count($b) - 1])) {
            return false;
        }
        [$short, $long] = count($a) <= count($b) ? [$a, $b] : [$b, $a];
        $rest = array_slice($long, 0, -1);
        foreach (array_slice($short, 0, -1) as $token) {
            if (! array_any($rest, static fn (string $r): bool => self::sameWord($token, $r))) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $tokens
     * @param  list<string>  $words
     */
    private static function hasWord(array $tokens, array $words): bool
    {
        foreach ($tokens as $token) {
            if (array_any(self::NOT_MEAT, static fn (string $w): bool => str_contains($token, $w))) {
                continue;
            }
            foreach (self::forms($token) as $form) {
                foreach ($words as $w) {
                    if ($form === $w || str_starts_with($form, $w) || (mb_strlen($w) >= self::SUFFIX_MIN && str_ends_with($form, $w))) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
