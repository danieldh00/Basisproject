<?php

/*
 * Laravel MCP (P5, ADR 0019). Only the settings this app uses; the package defaults cover the rest.
 */

return [

    // Dynamic client registration only accepts redirect URIs on these prefixes (claude.ai custom connectors).
    'redirect_domains' => [
        'https://claude.ai/',
        'https://claude.com/',
    ],

    'custom_schemes' => [],

    // Browser origins allowed to call /mcp. claude.ai calls from its servers (no Origin); APP_URL is always allowed.
    'allowed_origins' => [
        'https://claude.ai',
        'https://claude.com',
    ],

    // null = APP_URL (RFC 8414 issuer).
    'authorization_server' => null,

    'tool_search' => [
        'max_tool_calls' => 10,
        'max_output_bytes' => 65_536,
    ],

    'clients' => [],

];
