---
name: recept-maken
description: Use before every create-recipe or update-recipe. Says how a recipe must be delivered so the phone app can scale it and cook it step by step, including heat levels, timers and the step drawings.
---

# Adding a recipe

The owner cooks from the phone: one step at a time, large, with the next step as a preview. Write for that screen.
Talk to the owner in their language (Dutch by default) and write the recipe text in that language too; only these rules
and the tool fields are English. Call `list-recipes` first so you do not add a recipe twice; use `update-recipe` to change one.

## Choose the device

`appliance` is one of: `kamado`, `instant_pot_pro`, `le_creuset`, `stainless_pan`, `sauce`. A sauce is always `sauce`,
whatever pan it is made in. A pan recipe also gets `heat_source`: `ceramic` (the owner's hob, levels 1 to 9), `induction`,
`gas`, `electric` or `oven`. Ask which one when the recipe is for the stainless pan and you do not know.

## Photo (mandatory)

- Every new recipe needs `image_url`: a real photo of this dish from the internet. Search the web for the dish name, pick a
  direct link to a `.jpg`, `.png` or `.webp` (https, at least 800 px wide, the finished dish, no text overlay or logo).
  Recipe sites and Wikimedia Commons work well. Never invent a link.
- The server downloads the photo in the background and keeps its own copy. `create-recipe` answers `image.status: pending`;
  `get-recipe` shows `ready`, or `failed` with an `error` (`blocked_host`, `not_image`, `too_large`, `download`, ...). On
  `failed`, find another link and send it with `update-recipe` (`image_url`).

## Quantities and scaling

- Write all quantities for `scale_amount`. With meat or fish as the main part: `scale_by: "weight"`, `scale_amount` in
  grams, `scale_label` = the name of that ingredient (for example "Varkensschouder"). Otherwise `scale_by: "servings"` and
  the number of servings. The app scales every ingredient linearly from the amount the owner picks.
- Give `quantity` as a number and `unit` as `g`, `kg`, `ml`, `l`, `el`, `tl`, `stuks` and so on. Use grams and millilitres for
  weights and volumes (the app shows kg and l above 1000). No quantity means "to taste": leave `quantity` out.
- Set `scales: false` on lines that do not grow with the amount: charcoal and wood chunks, a splash of vinegar, a bay leaf.
- Set `step` on each ingredient line to the number of the step (1 is the first) where it is used. The cook view shows the
  lines of the current step, with the scaled amount, above the step text. A line used in two steps: split it into two lines
  with their own quantities. Leave `step` out only for a line that belongs to no step.
- `timer_scales: true` only for a time that depends on the size of the piece (smoking, braising, roasting). Never for a
  fixed time (resting 10 minutes, toasting spices).

## Steps

- One action per step, in the order of cooking, about 25 words at most. Start with the verb. No numbering in the text.
- Prepare ahead in the first steps (cut, season, light the kamado); the app shows the next step as "Straks" so the owner
  can prepare while cooking.
- `timer_seconds` for every step that waits. `heat_level` (1 to 9) for pan steps on a hob; `temperature_c` for kamado,
  oven and Instant Pot steps. Only one of the two per step.
- `done_when` says how to see that the step is done ("the skin lifts easily from the pan", "core 92 °C"). Add it wherever
  a cook would otherwise guess.
- `total_minutes` is the total time for `scale_amount`; `temperature_c` on the recipe is the main temperature.

## Drawings (`illustration_svg`)

Draw one small picture per step when it helps, and always for the main steps. Rules:

- A single `<svg viewBox="0 0 300 150">` starting with a background `<rect width="300" height="150" fill="#fff7ed"/>`.
- Flat shapes only: `path`, `circle`, `ellipse`, `rect`, `line`, `polygon`, `text`, `g`, gradients. No scripts, links, images,
  `<style>` or filters: the server removes them and refuses the drawing when it is not a plain SVG.
- Show the device, the food and what matters in this step: smoke and a thermometer for the kamado, a lit ring under the
  pan for the hob, the steam valve for the Instant Pot. Palette: warm oranges and browns (#9a3412, #ea580c, #c2410c),
  greys for steel (#a8a29e, #d6d3d1), dark #292524 for handles and the hob.
- Maximum 30,000 characters; keep it under 3,000.
- With `update-recipe` you send the full `steps` list, but a step without `illustration_svg` keeps its current drawing (same position). Send an empty string to remove a drawing and a new SVG to replace it. If you insert or delete a step, positions shift: resend the drawings so they stay with the right step. `get-recipe` leaves the drawings out (it only says `has_illustration`).

## Check before sending

Read the recipe back: can it be cooked from the phone without knowing the dish? Is every wait a timer, every hob step a
level? Then call `create-recipe`.

## Pairing profile (for the wine match)

Give every recipe a `pairing` (ADR 0066) so the app can suggest a wine from the cellar: `richness` and `acidity` from 1 to
5, `spice` and `sweetness` from 0 to 5, `protein` (red_meat, white_meat, fish, shellfish, vegetarian, cheese, dessert or
other) and optionally a one-sentence `hint` on which wine fits, in the language of the user. Add it to older recipes with
`update-recipe` when you touch them. The skill `wijn-toevoegen` explains the rest.
