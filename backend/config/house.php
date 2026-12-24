<?php

/*
 * Live 3D house. `light_dir` is the folder that this app shares with the container that computes the light of a lifelike
 * room (ADR 0103). Empty = no such container on this host (local development, CI): nothing can be sent and nothing shows.
 */
return [
    'light_dir' => rtrim((string) env('HOUSE_LIGHT_DIR', ''), '/'),
];
