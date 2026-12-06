<?php

/*
 * Cloudflare Access in front of the app (ADR 0013). The origin checks the Access JWT itself, so a hostname
 * that is attached to the tunnel without an Access policy is not open to the internet.
 * Both values come from Zero Trust → Access → Applications → <app> (team domain and "Application Audience (AUD) Tag").
 * Empty = check off (local development, CI, smoke test).
 */
return [
    // e.g. myteam.cloudflareaccess.com (without https://)
    'team_domain' => (string) env('CF_ACCESS_TEAM_DOMAIN', ''),
    'aud' => (string) env('CF_ACCESS_AUD', ''),
];
