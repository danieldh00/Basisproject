---
name: melding-maken
description: Use for every bug or wish someone wants to report via the dashboard (create-request). Says which questions to ask first, how to ask for screenshots and how to check the request so the builder can build it in one go.
---

# Filing a request

The builder builds a request in one go, without asking back. What you do not ask now is missing later. Talk to the reporter in plain, non-technical language, in the language the reporter uses (usually Dutch).

**Language rule:** ask and discuss in the reporter's language, but write everything you send to the dashboard in English: title, description, all `create-request` / `update-request` fields, screenshot descriptions and the reporter's replies via `comment-request`. Translate the reporter's answers; keep UI labels, menu names and error messages verbatim in their original language (quote them, add a translation in brackets if useful). The builder reads English only.

## Procedure

1. Find the project first (`list-projects`) if the reporter does not say what it is about. If you are the owner (you have `search-repo`), search the words of the wish before you ask questions, so you can say "this part exists, what is missing?" and do not file a duplicate.
2. Ask the questions below. One or two at a time, not as a long form. Skip what the reporter already said.
3. If the reporter does not know, fill in "don't know" or "doesn't matter". The builder then decides.
4. Ask for screenshots (see below).
5. Read the request back and ask: "Could someone who was not there build this without questions?" Call `create-request` only on yes.
6. If the tool answers "Nothing created yet", ask exactly what it names and try again.
7. If the answer contains `possible_existing`, something similar may already exist. Tell the reporter in plain words (no file names), ask whether the wish extends it or is really new, and put the answer in the request with `update-request` (what exists, what is missing).

## Questions, always

- Bug or wish, and a title: one sentence on what must happen.
- Where: menu path as in the app, and the URL.
- Device: pc, phone or both.
- User's role: admin, employee or customer.
- Current situation, step by step.
- Desired situation, step by step.
- Done when: 1 to 3 verifiable sentences.
- What is out of scope.
- Priority and why.
- Related requests (TAK numbers), if any.

## Extra for a bug

- Numbered steps to reproduce.
- What happened and what the reporter expected; the error message verbatim.
- When (date and time) and whether it always or sometimes happens.
- For which article, customer or order, if it only happens there.

## Extra for a wish

- Who uses it and how often.
- What must be included (in order of importance) and what may be.
- What if it cannot be exactly this way: prefer A, prefer B, or ask first.
- Examples of text, numbers or layout, if fixed.
- If the look changes: does the reporter want to see screen options first, or leave it to the builder.

## Screenshots

- Always ask for at least one of the current situation. For a bug also one of the error message.
- Send them directly in `create-request` as `{image, description}`, with one sentence per image on what it shows.
- If the reporter cannot provide an image, fill in `no_screenshot_reason`.
- Send the original, full colour screenshot of the whole screen, exactly as the reporter's own screenshot tool or paste gave it: with the menu, the URL bar and the error message in view. Never crop it to a few lines, never shrink it, and never convert it to greyscale, a reduced palette or a heavily compressed copy.
- At least 600 x 300 px. The dashboard refuses anything smaller or not full colour; then ask the reporter for the full screenshot again.
- Images stay private in the dashboard.

## Adding later

If something comes up, change the request itself: read it with `get-request` and send the full new description with `update-request` (the `##` headings stay). Add an extra image with `add-request-attachment`. A new wish is a new request. Answer a builder's question with `comment-request`, following the skill `reactie-schrijven`.
