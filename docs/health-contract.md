# Health contract v1

How an application exposes its health and urgent logs to the dashboard's status monitor (ADR 0071). Written in English because it is handed to the agents of other projects. Contains no secrets and no hostnames.

The monitor calls two endpoints every 15 minutes, from the server that runs the dashboard, with one read-only token per application.

## Authentication

- `Authorization: Bearer <token>` on every call. The token is random, at least 32 characters, made for this purpose only, and gives access to these two endpoints and nothing else.
- Compare it in constant time (`hash_equals`, `crypto.timingSafeEqual`), keep it in the application's secret store (never in the repository, never in a log), and rate-limit the endpoints (60 requests a minute).
- HTTPS only. The monitor never follows a redirect, so do not redirect these endpoints.
- Wrong or missing token: `401` with an empty or generic body. Never tell which part was wrong.
- Behind Cloudflare Access: the dashboard can add `CF-Access-Client-Id` and `CF-Access-Client-Secret` of a service token. Give that service token a policy for only these two paths.

## `GET <health url>` (for example `/health`)

```json
{
  "contract": 1,
  "status": "ok",
  "version": "1.4.2",
  "checks": [
    { "name": "database", "status": "ok" },
    { "name": "queue", "status": "degraded", "detail": "backlog 900 jobs" }
  ]
}
```

- `contract` is the number `1`. `status` is `ok`, `degraded` or `down`; the same three values for each check. `version` and `checks` are optional (at most 30 checks, `name` at most 60 and `detail` at most 200 characters).
- HTTP `200`. A `503` with the same body is also fine when `status` is `down`. Anything else counts as a failure.
- `degraded` means "works, but look at it": the dashboard shows it amber and makes no ticket. `down` (or no answer) makes a ticket after two failed checks in a row.
- Check real dependencies cheaply (a `SELECT 1`, a queue length, free disk space), not the whole application. The answer must come within 10 seconds, and be smaller than 256 KB.
- Put nothing in it that helps an attacker: no hostnames, IP addresses, connection strings, dependency versions or stack traces. `detail` is a short human sentence.

## `GET <health url>/logs` (for example `/health/logs`)

Query parameters, all optional:

| Parameter | Meaning |
|---|---|
| `min_level` | `error`, `critical`, `alert` or `emergency`. Return only entries at this level or higher. Default `critical`. |
| `cursor` | The `next_cursor` of the previous answer. Opaque, at most 200 printable ASCII characters, no spaces. |
| `since_time` | ISO 8601 time. Only used when there is no `cursor` (the first call): return entries from this moment. |
| `limit` | At most 100 (the monitor sends 100). |

```json
{
  "contract": 1,
  "entries": [
    {
      "id": "8f2c1d",
      "level": "critical",
      "time": "2026-12-21T05:02:11Z",
      "message": "Payment provider refused the charge for order 1201",
      "fingerprint": "payments.charge.refused",
      "context": { "provider": "mollie", "http_status": 422 }
    }
  ],
  "next_cursor": "8f2c1d"
}
```

- Oldest entry first. `next_cursor` points just after the last returned entry; when there is nothing new, return the same cursor you were given (or `null`).
- `time` is UTC with a `Z` or an offset. `message` at most 500 characters. `context` is optional, small and flat.
- `fingerprint` is optional and names the kind of problem, not the occurrence: the same problem must give the same fingerprint (an exception class plus a stable code location, or a fixed key). Without it the dashboard normalises the message (numbers and ids removed). One open ticket exists per fingerprint; repeats are only counted.
- **Scrub before you return.** No passwords, tokens, API keys, session ids, personal data (names, e-mail addresses, phone numbers, addresses), request bodies or SQL with values. The dashboard redacts bearer tokens and long token-like strings as a second line of defence, but the application is responsible.
- Only urgent entries: the application's own `critical` and up (PSR-3 `critical`, `alert`, `emergency`; or the equivalent), plus `error` when the owner asks for it. Never debug or info noise.
- The monitor makes at most 5 new tickets per check; a flood of different entries does not flood the board.
- If the application has no log store, answer `404`. The dashboard then shows "logs niet beschikbaar" and still monitors `/health`.

## What the dashboard does with it

- State per application: working, limited, not reachable, or not checked yet; uptime over 24 hours and 7 days.
- A ticket on the board of the linked project for an outage and for each new urgent log problem, mail to the addresses set for the monitor, and a push to the owner and the project's members. A recovery adds a note to the ticket and sends a mail.
- A plain URL monitor (no contract) only checks that a GET answers with the expected status code (default 200).
