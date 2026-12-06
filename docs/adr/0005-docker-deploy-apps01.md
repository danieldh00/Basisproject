# ADR 0005: Docker-deploy op apps01 met GHCR-images en pull-updates

- Status: aanvaard (binnen het goedgekeurde Fase 1-plan, pakket P0.7)
- Datum: 2026-12-06

## Context

Het dashboard draait op Daniëls eigen Proxmox-server (Docker-host apps01), extern bereikbaar via
Cloudflare Tunnel achter Cloudflare Access. De repo is publiek (ADR 0003). Er zijn twee stacks op
dezelfde host: test volgt `master`, productie volgt releases (afwijking 7, akkoord). De server moet
zelf images trekken; Claude mag geen losse servercommando's uitvoeren.

## Besluit

- Twee images in GHCR, gebouwd door `.github/workflows/images.yml`:
  `basisproject-app` (PHP-FPM; ook voor queue, scheduler en migrate) en `basisproject-web`
  (Caddy met de gebouwde SPA, proxyt `/api`, `/sanctum` en `/up` via FastCGI naar app).
  Tags: `:master` + `:sha-…` bij push op master; `:X.Y.Z`, `:X.Y` en `:stable` bij een versietag.
  Met SBOM, provenance en Trivy-imagescan. Een PR bouwt en draait de rooktest, maar pusht niets.
  Publiceren gebeurt per digest zonder tag; de rooktest en Trivy draaien op precies die digest, en pas
  daarna krijgt hij zijn tags. Een image dat niet getest en gescand is, komt zo nooit op `:master` of `:stable`.
- Eén `ops/compose.yaml` voor beide stacks; per stack een map met `.env`, `images.env` en `secrets/`.
- Updates: systemd-timer draait servertaak 0002, die de kanaal-tag naar een digest oplost en alleen bij
  een nieuwe digest bijwerkt, met healthcheck en automatisch terugrollen van images.
- Infrawijzigingen (ops/) gaan via servertaak 0003 op een vaste commit-SHA.
- Database: twee rollen zonder superuser-rechten. `app_migrate` bezit het schema en migreert,
  `app` heeft alleen DML via default privileges.
- TLS eindigt bij Cloudflare; Caddy luistert intern op :8080 en zet de beveiligingsheaders, CSP en
  `X-Robots-Tag` (noindex tot go-live).

## Alternatieven

- **Push-deploy vanuit GitHub Actions (SSH naar apps01)**: afgewezen. Vereist inkomende toegang en
  een SSH-sleutel in GitHub, terwijl de host nu alleen uitgaand verkeer kent.
- **Watchtower**: afgewezen. Geen migratiestap, geen healthcheck-gestuurd terugrollen, en een extra
  container met toegang tot de Docker-socket.
- **Nginx + aparte PHP-image**: Caddy is kleiner te configureren en doet FastCGI zelf.
- **Eén databaserol**: afgewezen (standaard: minimale rechten, ASVS L2).

## Gevolgen

- Migraties moeten achterwaarts compatibel zijn met de vorige image (expand/contract).
- GHCR-packages moeten publiek zijn, of de server logt in met een `read:packages`-token.
- `images` wordt een verplichte check. Release-tags moeten met de release-PAT gepusht worden, anders
  start de imagebuild niet (tags van `GITHUB_TOKEN` triggeren geen workflows).
- Back-ups, schijfbewaking en mail volgen in P0.8.

## Aanvulling 2026-12-06: bestaande tunnel en installatie vanaf PVE

- Op apps01 draait al een cloudflared-container voor andere diensten. Daniël heeft gekozen die te hergebruiken:
  `TUNNEL_MODE=shared`. Servertaak 0002 koppelt die container aan het interne `tunnel`-netwerk van de stack en
  doet dat bij elke timerrun opnieuw, zodat het ook werkt nadat de container opnieuw is aangemaakt. De public
  hostname wijst naar `http://<stack>-web:8080`, een netwerkalias die per stack uniek is. Ook nu worden er
  geen hostpoorten gepubliceerd. `TUNNEL_MODE=own` (eigen cloudflared per stack) blijft mogelijk.
- Draait de bestaande cloudflared met `network_mode: host`, dan kan hij niet aan een stacknetwerk. Dan stopt 0009
  met advies. Alleen met `--loopback` (0008) of `BP_TUNNEL_MODE=loopback` volgt `TUNNEL_MODE=loopback`.
  Voorgesteld door Claude; de keuze valt bij de installatie. Omkeerbaar door TUNNEL_MODE te wijzigen. Werking:
  - web publiceert alleen op `127.0.0.1:18080` (test) of `18081` (prod), via `ops/compose.loopback.yaml`; de route
    wordt `http://localhost:<poort>`. Dit is de enige hostpoort. 0009 controleert `/up` vanaf de host.
  - Docker publiceert geen poorten voor een container die alleen aan interne netwerken hangt. Daarom krijgt web één
    extra bridgenetwerk, met masquerading uit (geen NAT).
  - Vereist Docker Engine 28 of nieuwer (0009 controleert dat): oudere versies laten hosts in hetzelfde L2-segment
    het containeradres direct bereiken, ondanks de binding op 127.0.0.1.
  Restrisico's:
  - Lokale processen op apps01 bereiken web zonder Cloudflare Access. Met `CF_ACCESS_AUD` ingevuld geeft de
    origin-controle (ADR 0013) zonder geldige `Cf-Access-Jwt-Assertion` een 403 op `/api` en `/sanctum`; alleen de
    statische SPA en `/up` blijven bereikbaar. Daarachter zit nog de eigen login met 2FA.
  - Andere LAN-hosts krijgen zonder NAT in de praktijk geen antwoord, maar apps01 zelf wel: web kan diensten
    bereiken die op apps01 op een niet-loopbackadres luisteren (sshd, gepubliceerde poorten van andere containers).
    Dichtzetten met een hostfirewallregel is een vervolgpunt.
- Servertaak 0008 draait op de Proxmox-host en richt de VM apps01 in één keer in via de QEMU guest agent
  (of via ssh). Invoer zoals hostnamen en tokens gaat alleen via stdin naar servertaak 0009 in de VM.
