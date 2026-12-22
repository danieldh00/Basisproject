---
name: reactie-schrijven
description: Use for every comment a human reads, for example comment-request or comment-task. Says how to write short, non-technical and with a fixed structure.
---

# Writing a comment

The reader is a reporter or the owner, not a programmer. Write so they get it in ten seconds.

## Rules

- At most about 80 words.
- Plain language. No IDs, file names, function names, commit hashes or HTML/CSS terms. Say "the button top right", not "the button in the header".
- Refer to a request by its TAK number and title, not by an internal id.
- One topic per comment.
- Builder to reporter or owner: write in the reader's language (Dutch by default).
- Reporter or owner to builder (answers to a builder's question, extra info): write in English, translating what the person said. Keep UI labels and error messages verbatim.

## Test instructions

`test_instructions` (status `testing`) follow the same rules: the reader's language, plain words, numbered steps of what to do and what should happen. No headings, no promise that it works.

## Structure

Use fixed headings in this order. Leave out a heading that does not fit.

1. **What I do**: what is happening or happened, in one or two sentences.
2. **What changes**: what the reader will see or can do differently.
3. **Question**: one clear question, if you need something. For a choice give two or three options and say which you recommend.

## Example (Dutch reader)

> **Wat ik doe**: ik heb de zoekbalk op de artikelpagina aangepast.
> **Wat er verandert**: je kunt nu ook op artikelnummer zoeken, niet alleen op naam.
> **Vraag**: moet zoeken ook in gearchiveerde artikelen? Ik raad nee aan: de lijst blijft overzichtelijk.
