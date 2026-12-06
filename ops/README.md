# Ops: draaien op apps01

Twee stacks op dezelfde host, elk met een eigen database, geheimen en Cloudflare Tunnel:

| Stack | Volgt | Image-tag | Bijwerken |
|---|---|---|---|
| `dashboard-test` | `master` | `:master` | automatisch, timer elke 15 min |
| `dashboard-prod` | releases | `:stable` | automatisch, timer elke 15 min (verandert alleen bij een release) |

```
Cloudflare Access ─ Tunnel ─ cloudflared ─ web (Caddy :8080) ─ app (PHP-FPM :9000) ─ db (PostgreSQL)
                                                               queue, scheduler ──┘
```

Netwerken: `data` (db + Laravel-services), `web` (Caddy + app), `tunnel` (cloudflared + Caddy) zijn
intern; alleen `egress` (cloudflared, queue, scheduler) heeft internet, voor de tunnel en later mail
(uitgaande calls lopen via queue-jobs, niet vanuit `app`).

## Mappen op de server

```
/opt/dashboard/<stack>/
├─ repo/          checkout van deze repo op een vaste commit (compose, servertaken)
├─ .env           stack-instellingen (0600), sjabloon: ops/stack.env.example
├─ images.env     vastgezette image-digests (schrijft servertaak 0002)
├─ images.prev.env vorige digests, voor terugrollen
└─ secrets/       0700; bestanden 0444: app_key, db_*_password
```

## Eerste installatie: in één keer vanaf de Proxmox-host (aanbevolen)

Servertaak 0004 draait op de PVE-host en richt de VM `apps01` volledig in via de QEMU guest agent:
Docker, stack `dashboard-test`, geheimen, hostnaam, koppeling aan je bestaande cloudflared-container,
eerste start, update-timer en controle van `/up`. `<sha>` is de commit op `master` (staat in de PR).

- [ ] In de VM: `qemu-guest-agent` geïnstalleerd en "QEMU Guest Agent" aan in de VM-opties
      (of gebruik `--ssh root@<adres>`).
- [ ] Cloudflare Access: applicatie op de hostname, alleen Daniël, met verplichte 2FA bij de IdP.
- [ ] GHCR-packages `basisproject-app` en `basisproject-web` publiek (zie `docs/GITHUB-INSTELLINGEN.md`).
- [ ] Op de PVE-host als root:
      ```sh
      curl -fsSLO https://raw.githubusercontent.com/danieldh00/Basisproject/<sha>/ops/servertaken/0004-vanaf-pve-inrichten.sh
      less 0004-vanaf-pve-inrichten.sh
      bash 0004-vanaf-pve-inrichten.sh <sha>
      ```
      Opties: `--vm <naam|vmid>` (standaard `apps01`), `--cloudflared <container>` (standaard automatisch),
      `--own-tunnel` (eigen tunnel per stack, vraagt het token), `--loopback` (bestaande cloudflared met
      `network_mode: host`; het script vraagt hier zelf om), `--prod` (pas na P0.6 en een release).
- [ ] In je bestaande tunnel: public hostname → de route die het script aan het eind toont:
      `http://dashboard-test-web:8080`, of `http://localhost:18080` met `--loopback`
      (web luistert dan alleen op 127.0.0.1, `TUNNEL_MODE=loopback`).
- [ ] Controle: `https://<hostnaam>/up` geeft 200 achter Access.

Nogmaals draaien met een nieuwere SHA is veilig (idempotent). Via de agent zie je de uitvoer pas aan het
eind; live meekijken kan in de VM met `tail -f /var/log/dashboard-inrichten.log`.

## Eerste installatie met de hand (per stack)

Afvinklijst; voer uit in deze volgorde. `<sha>` is de commit op `master` die je wilt draaien.
Gebruik je je bestaande cloudflared-container, zet dan in `.env` `TUNNEL_MODE=shared` en
`SHARED_CLOUDFLARED_CONTAINER=<naam>` en sla de tunnel- en tokenstappen over.
Wissel je later van `own` naar `shared`, haal dan de oude container weg: in de stackmap
`docker rm -f <stack>-cloudflared-1` (compose ruimt een service uit een uitgeschakeld profiel niet zelf op).

- [ ] Cloudflare Zero Trust: maak een tunnel (remote-managed) per stack en kopieer het token.
      Public hostname van de tunnel → service `http://web:8080`.
- [ ] Cloudflare Access: applicatie op die hostname, alleen Daniël, met verplichte 2FA bij de IdP.
- [ ] GHCR-packages `basisproject-app` en `basisproject-web` publiek (zie `docs/GITHUB-INSTELLINGEN.md`),
      of `docker login ghcr.io` op de server met een token met alleen `read:packages`.
- [ ] `sudo git clone https://github.com/danieldh00/Basisproject.git /tmp/bp && sudo git -C /tmp/bp checkout <sha> && sudo /tmp/bp/ops/servertaken/0001-stack-aanmaken.sh dashboard-test <sha>`
- [ ] Vul in `/opt/dashboard/dashboard-test/.env`: `APP_URL`, `APP_DOMAIN`.
- [ ] Tunneltoken als geheim (plak het token, Enter, Ctrl-D):
      `sudo sh -c 'umask 077; cat > /opt/dashboard/dashboard-test/secrets/tunnel_token && chmod 0444 /opt/dashboard/dashboard-test/secrets/tunnel_token'`
- [ ] `sudo /opt/dashboard/dashboard-test/repo/ops/servertaken/0002-stack-bijwerken.sh dashboard-test`
- [ ] Timer: `sudo cp /opt/dashboard/dashboard-test/repo/ops/systemd/dashboard-update@.* /etc/systemd/system/ && sudo systemctl daemon-reload && sudo systemctl enable --now dashboard-update@dashboard-test.timer`
- [ ] Controle: `https://<hostnaam>/up` geeft 200 achter Access; `systemctl list-timers 'dashboard-update@*'`.
- [ ] Back-ups en schijfbewaking: pakket P0.8.

Productie: dezelfde stappen met `dashboard-prod`, pas na de eerste release (tag `vX.Y.Z` → image `:stable`).

## Servertaken

| Taak | Doel |
|---|---|
| `0001-stack-aanmaken.sh <stack> <sha>` | mappen, repo op commit, geheimen, `.env`-sjabloon |
| `0002-stack-bijwerken.sh <stack> [--force]` | nieuwste images van het kanaal; migreren, herstarten, healthcheck, bij falen terugrollen |
| `0003-repo-bijwerken.sh <stack> <sha>` | infrawijziging (ops/) doorvoeren: repo naar nieuwe commit, dan 0002 |
| `0004-vanaf-pve-inrichten.sh <sha> [opties]` | op de PVE-host: alles hieronder in één keer, via de guest agent |
| `0005-apps01-inrichten.sh` | in de VM (aangeroepen door 0004): Docker, 0001, `.env`, tunnel, 0002, timer, `/up` |

App-wijzigingen komen vanzelf binnen via images. Wijzigingen in `ops/` vragen servertaak 0003 met
de nieuwe SHA (staat in de PR).

## Lokaal of in CI testen

`ops/smoke-test.sh <app-image> <web-image>` start de hele stack met wegwerpgeheimen en controleert de
keten web → app → db, de beveiligingsheaders, noindex en de databaserollen.
