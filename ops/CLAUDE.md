# ops/CLAUDE.md

Docker setup and server work for apps01. Decision: `docs/adr/0005-docker-deploy-apps01.md`.
Instructions for Daniël: `ops/README.md`.

## Rules

- **No hostnames, IP addresses, tokens or secrets** in this folder: the repo is public. Everything that
  differs per server lives in `<stackfolder>/.env` and `<stackfolder>/secrets/` on the server.
- Claude never runs loose commands on the server. Server work = a server task in `servertaken/` plus an entry in
  `servertaken.sh` (skill `/servertaak`), started through the owner's gate or by Daniël, from a fixed commit SHA (ADR 0110).
- Base images and actions pinned to digest/SHA. Update them in their own PR.
- Containers run as non-root, `read_only`, `cap_drop: [ALL]`, `no-new-privileges`. Exception: `db`
  (entrypoint starts as root, keeps only CHOWN/DAC_OVERRIDE/FOWNER/SETGID/SETUID, not read_only). No
  ports are published on the host; the only entrance is the Cloudflare Tunnel. Only exception: with
  `TUNNEL_MODE=loopback` (cloudflared with host network) web publishes on `127.0.0.1` (`compose.loopback.yaml`, ADR 0005).
- The app uses database role `app` (DML only). Only the `migrate` service uses `app_migrate`
  (DDL). The superuser is only for init and server tasks.
- Migrations are backward compatible with the previous image (expand/contract), so rolling back
  images is always possible.
- If you change compose or Dockerfiles, run `ops/smoke-test.sh` (CI job `images` does too).
