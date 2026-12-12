<?php

namespace App\Providers;

use App\Domains\Github\App\GithubInstallationLinked;
use App\Domains\Mail\DefaultMailManager;
use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\GraphTransport;
use App\Domains\Mail\MailLog;
use App\Domains\Microsoft\MicrosoftConnection;
use App\Domains\Project\ImportGithubReposJob;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One token per worker process, kept in memory (see GraphTokenProvider).
        $this->app->singleton(GraphTokenProvider::class, static fn (): GraphTokenProvider => new GraphTokenProvider(
            // The verified Microsoft 365 koppeling (ADR 0045), otherwise the GRAPH_* environment (ADR 0012).
            static fn (): array => MicrosoftConnection::credentials(),
        ));

        // Default mailer follows the verified Microsoft 365 koppeling while MAIL_MAILER is the `log` placeholder.
        $this->app->extend('mail.manager', static fn (mixed $manager, Application $app): DefaultMailManager => new DefaultMailManager($app));
    }

    public function boot(): void
    {
        // Fail loudly on lazy loading (N+1), silently discarded attributes and missing attributes.
        Model::shouldBeStrict(! $this->app->isProduction());

        // The SPA signs in with cookies only; there is no personal_access_tokens table. Without this a bearer token on
        // /api (for example a builder token sent to the wrong address, ADR 0034) made Sanctum query that table: a 500.
        Sanctum::getAccessTokenFromRequestUsing(static fn (): ?string => null);

        // Behind Cloudflare Tunnel and the web container: trust only the configured proxies, so the
        // client IP used for rate limiting comes from X-Forwarded-For as set by the web container.
        TrustProxies::at(self::trustedProxies(config()->array('app.trusted_proxies')));

        // GitHub App installed or changed (ADR 0021): the Project domain turns the chosen repositories into projects.
        Event::listen(GithubInstallationLinked::class, static function (): void {
            ImportGithubReposJob::dispatch();
        });

        // Maillog (ADR 0049): every mail that went out.
        Event::listen(MessageSent::class, static function (MessageSent $event): void {
            MailLog::sent($event->sent->getSymfonySentMessage());
        });

        // Mailer `graph` (ADR 0012): Microsoft Graph sendMail as the configured sender mailbox.
        Mail::extend('graph', fn (): GraphTransport => new GraphTransport(
            $this->app->make(GraphTokenProvider::class),
            static fn (): string => MicrosoftConnection::verifiedMailbox() ?? config()->string('mail.from.address'),
        ));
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
