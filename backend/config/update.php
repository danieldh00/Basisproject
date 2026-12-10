<?php

/*
 * Update from the app (ADR 0046). Two host folders are mounted into the app container: the app writes a request file
 * in `request_dir`; the host script (servertaak 0002) reads and deletes it and writes its progress in `status_dir`
 * (read-only here). Empty = not set up on this host (local development, CI): the Versie screen then has no button.
 */
return [
    'request_dir' => rtrim((string) env('UPDATE_REQUEST_DIR', ''), '/'),
    'status_dir' => rtrim((string) env('UPDATE_STATUS_DIR', ''), '/'),
];
