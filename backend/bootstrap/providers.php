<?php

use App\Domains\Mcp\McpServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    McpServiceProvider::class,
];
