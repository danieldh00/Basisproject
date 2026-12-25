---
name: wijn-toevoegen
description: Use before every create-wine, update-wine or set-wine-verdict, and when the owner sends a photo of a wine label or a Vivino export. Says how to look a wine up, fill its taste profile honestly, and talk to an owner who does not know wine vocabulary.
---

# Adding a wine to the cellar

The owner keeps a wine cellar in the dashboard and matches wines with recipes. Assume no wine knowledge: the owner does
not recognise tannin, oak or acidity in a glass, only whether they like it. So you do the technical work and you
talk in plain words in the owner's language (Dutch: "zacht", "fris", "houtig"), never in jargon without explaining it.

## From a photo of a label

1. Read the label: name, producer, vintage, kind (red, white, rose, sparkling, orange, dessert, fortified), region.
2. Call `list-wines`. The same wine (name, producer, vintage) already there: `update-wine` and raise `bottles`.
3. Search the web for the wine. Prefer the producer's page, then wine retailers and critics. Collect grapes, alcohol,
   drink window, typical price, tasting notes and which dishes fit.
4. `create-wine` with `bottles` (ask when you do not know), the profile and `sources` (https links of the pages you used).

## The six taste traits (1 to 5)

`body`, `acidity`, `tannin`, `sweetness`, `oak`, `fruit`. Derive them from the tasting notes you found, for example "full,
grippy, vanilla" is body 5, tannin 4, oak 3. Rules that keep the match honest:

- Leave a trait out when you cannot find or reasonably derive it. Never fill all six by default.
- Whites and rosés have little tannin (1 or 2). A sparkling or dry white with no oak is oak 1.
- Every value you estimated instead of found goes in `estimated` (also `drink_from`, `drink_until`, `price_cents`, `vintage`).
  The app shows "geschat" next to it. Without a vintage on the label you cannot give a drink window: estimate and list it.
- Never invent a source. No source found: give no `sources` and say so to the owner.

## Bottle photo

Give every wine an `image_url`: a direct https link to a plain photo of the bottle. The owner often does not know a wine by
name but does recognise the bottle. Use an ordinary web or image search (Google-style) and take a mainstream wine shop,
a producer site or Wikimedia Commons; never Vivino or an obscure site. Pick a jpg, png or webp at least 400 px high. Check
`get-wine` later: `image.status` `failed` has an `error`; send another link then.

## From a Vivino export

The export is a `cellar.csv` (wine, producer, vintage, region, country, type, bottles). Do the rows one by one: `list-wines`
first, `create-wine` per row, the profile from the same web research as above. It can be long: do 10 to 15 rows at a time
and tell the owner where you are.

Wines the owner drank earlier (a history or ratings file, if there is one) go in with `bottles: 0`. The owner's own Vivino
rating is their own judgement, so you may turn it into a verdict with this fixed mapping: rating 4.0 and up is
`liked`, 3.0 to 3.9 is `ok`, below 3.0 is `disliked`. Put the Vivino rating in `notes` ("Vivino 4,2"). Never guess a
verdict for a wine without the owner's own rating, and never use the average rating of other Vivino users.

## The owner's verdict

Only the owner decides: `set-wine-verdict` with `liked` (lekker), `ok` (gaat wel) or `disliked` (niet lekker), optionally
`would_rebuy` and `impressions` (the plain words the owner used). Ask in plain words: "Was hij lekker, gaat wel, of niet lekker?".
A wine the owner drank earlier that is not in the cellar: `create-wine` with `bottles: 0`, then the verdict. From about 8 rated wines
the taste profile (`get-taste-profile`) becomes reliable; below 3 there is none. Say so plainly.

## In the shop

The owner sends a photo of a bottle and asks if it suits them. Look the wine up (steps 1 and 3), call `get-taste-profile`
and compare. Answer first (yes, maybe, no), then one or two reasons in plain words. When the profile is `none` or
`preliminary`, say that it is a guess. Do not add the wine to the cellar unless the owner buys it.

## Pairing with a meal

`suggest-wines` (wines for a recipe) and `suggest-recipes` (recipes for a wine) score on the traits. `skipped` counts what
could not be scored: wines without a profile (fill them) or recipes without a `pairing` (set it with `update-recipe`).
