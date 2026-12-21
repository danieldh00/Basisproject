<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    // App registration for mail via Microsoft Graph (ADR 0012). The secret comes from GRAPH_CLIENT_SECRET_FILE in the container.
    'microsoft_graph' => [
        'tenant_id' => (string) env('GRAPH_TENANT_ID', ''),
        'client_id' => (string) env('GRAPH_CLIENT_ID', ''),
        'client_secret' => (string) env('GRAPH_CLIENT_SECRET', ''),
    ],

    // Issues of a project's repository become tasks (ADR 0017). Read-only fine-grained token; the entrypoint sets
    // GITHUB_TOKEN from GITHUB_TOKEN_FILE, in the queue container only. Empty means sync is off.
    'github' => [
        'token' => trim((string) env('GITHUB_TOKEN', '')),
        'api_url' => (string) env('GITHUB_API_URL', 'https://api.github.com'),
    ],

    // External sources (ADR 0018): one folder per source (token, optional Cloudflare Access service token), mounted
    // in the queue container only. http:// base URLs only when allow_http is set (local tests); production is https.
    'external_sources' => [
        'secrets_dir' => (string) env('EXTERNAL_SOURCES_SECRETS_DIR', '/run/secrets/external_sources'),
        'allow_http' => (bool) env('EXTERNAL_SOURCES_ALLOW_HTTP', false),
    ],

    // Status monitor (ADR 0071): a failed call is repeated once after this pause, and a monitor only goes down after
    // this many failed runs in a row, so one hiccup never opens a ticket.
    'monitors' => [
        'retry_delay_ms' => (int) env('MONITORS_RETRY_DELAY_MS', 2000),
        'failures_before_down' => (int) env('MONITORS_FAILURES_BEFORE_DOWN', 2),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
