<?php

namespace App\Domains\Mcp\Tools\Wines;

use App\Domains\Wine\Impression;
use App\Domains\Wine\Verdict;
use App\Domains\Wine\WineInput;
use App\Domains\Wine\WineKind;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * The tool arguments for writing a wine, shared by create-wine and update-wine (ADR 0066).
 */
final class WineToolSupport
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema, bool $create): array
    {
        $name = $schema->string()->max(200)->description('Name of the wine as on the label, without producer and vintage');
        $kind = $schema->string()->enum(WineKind::values())->description('red, white, rose, sparkling, orange, dessert or fortified');
        $trait = static fn (string $what): Type => $schema->integer()->min(1)->max(5)->description($what.' on a scale of 1 (low) to 5 (high), from tasting notes or producer sheets you found; leave out when you cannot find or reasonably derive it');

        return [
            'name' => $create ? $name->required() : $name,
            'producer' => $schema->string()->max(200),
            'vintage' => $schema->integer()->min(1900)->max(2100)->description('Year of the harvest; leave out for non-vintage'),
            'kind' => $create ? $kind->required() : $kind,
            'grapes' => $schema->array()->items($schema->string()->max(60))->description('Grape varieties'),
            'region' => $schema->string()->max(120),
            'country' => $schema->string()->max(80),
            'alcohol_pct' => $schema->number()->min(0)->max(25)->description('Alcohol percentage, e.g. 13.5'),
            'bottles' => $schema->integer()->min(0)->max(999)->description('Bottles in the cellar'),
            'location' => $schema->string()->max(100)->description('Where in the cellar'),
            'drink_from' => $schema->integer()->min(1900)->max(2200)->description('First year to drink'),
            'drink_until' => $schema->integer()->min(1900)->max(2200)->description('Last year to drink'),
            'serving_temp_c' => $schema->integer()->min(0)->max(30),
            'price_cents' => $schema->integer()->min(0)->description('Typical shop price of one bottle in euro cents'),
            'body' => $trait('Body (light to full)'),
            'acidity' => $trait('Acidity (soft to fresh/sharp)'),
            'tannin' => $trait('Tannin (none, such as in whites, to grippy)'),
            'sweetness' => $trait('Sweetness (bone dry to sweet)'),
            'oak' => $trait('Oak influence (none to strongly woody)'),
            'fruit' => $trait('Fruitiness (restrained to ripe, fruit-forward)'),
            'aromas' => $schema->array()->items($schema->string()->max(40))->description('Up to 12 aromas in the language of the user, e.g. kers, vanille'),
            'pairs_with' => $schema->string()->max(1000)->description('Which dishes fit, in the language of the user'),
            'tasting_notes' => $schema->string()->max(3000)->description('Short tasting notes from the sources, in the language of the user'),
            'notes' => $schema->string()->max(3000)->description("The owner's own notes"),
            'sources' => $schema->array()->items($schema->string()->max(1000))->description('https links of the pages you used. Always give them; the app shows them.'),
            'estimated' => $schema->array()->items($schema->string()->enum(WineInput::ESTIMATABLE))->description('Fields you estimated instead of found on a source (for example drink_until, or a trait). The app shows "geschat" next to them. Never invent a value without listing it here.'),
            'image_url' => $schema->string()->max(1000)->description('https link to a photo of the bottle, so the owner recognises the wine by sight (they often do not know it by name). Find it with an ordinary web or image search (Google-style) on a mainstream wine shop (e.g. Gall & Gall, Wijnvoordeel, Albert Heijn, a producer site) or Wikimedia Commons; not Vivino or obscure sites. Pick a direct link to a jpg, png or webp of the plain bottle (or label), ideally at least 400 px high. The server downloads it in the background; get-wine shows image.status (pending, ready or failed with an error). On update: a new link replaces the photo.'),
        ];
    }

    /**
     * @return array<string, Type>
     */
    public static function verdictSchema(JsonSchema $schema): array
    {
        return [
            'verdict' => $schema->string()->enum(Verdict::values())->description('liked (lekker), ok (gaat wel) or disliked (niet lekker)')->required(),
            'would_rebuy' => $schema->boolean()->description('Would the owner buy it again'),
            'impressions' => $schema->array()->items($schema->string()->enum(Impression::values()))->description('Plain words for what stood out, only those the owner said'),
        ];
    }
}
