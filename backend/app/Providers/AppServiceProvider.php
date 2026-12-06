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
        TrustProxies::at(self::trustedProxies(config()->array('app.trusted_proxies')));
    }

    /**
     * Laravel only treats the string '*' as "trust the calling proxy"; an array ['*'] would be read as
     * a literal IP and trust nothing. The container sets TRUSTED_PROXIES='*' (PHP-FPM is reachable
     * from the web container only).
     *
     * @param  array<array-key, mixed>  $proxies
     * @return string|list<string>
     */
    public static function trustedProxies(array $proxies): string|array
    {
        $proxies = array_values(array_map(trim(...), array_filter($proxies, is_string(...))));

        return $proxies === ['*'] || $proxies === ['**'] ? $proxies[0] : $proxies;
    }
}
