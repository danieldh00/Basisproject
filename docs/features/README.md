# Features

One file per feature, so parallel PRs do not conflict on one shared list. Claude reads these files over MCP
(`get-repo-context`, `search-repo`, ADR 0052) to see what already exists before planning or building something.

Add, change or remove the file of a feature in the same PR as the feature, together with `docs/STAND.md`.

File `docs/features/<short-kebab-name>.md`, short and in this shape:

```md
# Feature name

What it does, in one sentence a non-developer understands.

Where: main folders or key files (3 to 5)
ADR: numbers, only if they exist
```

Use the words the app uses in its screens. Never put secrets, hostnames or customer data in these files.
