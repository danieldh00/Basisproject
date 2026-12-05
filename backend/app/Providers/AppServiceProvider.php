<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Fail loudly on lazy loading (N+1), silently discarded attributes and missing attributes.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Behind Cloudflare Tunnel and the web container: trust only the configured proxies, so the
        // client IP used for rate limiting comes from X-Forwarded-For as set by the web container.
        TrustProxies::at(config()->array('app.trusted_proxies'));
    }
}
