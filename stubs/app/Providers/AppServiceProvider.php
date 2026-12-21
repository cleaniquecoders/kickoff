<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\HostResolver;
use App\Http\Middleware\AlwaysAskOAuthConsent;
use App\Http\Middleware\EnsureUserIsNotSuspended;
use App\Mcp\LocalhostAuthCodeGrant;
use App\Services\Mcp\DnsHostResolver;
use App\Settings\AuthenticationSettings;
use App\Settings\BliptraceSettings;
use App\Settings\GeneralSettings;
use App\Settings\MailSettings;
use App\Settings\NotificationSettings;
use App\Settings\SeoSettings;
use Bliptrace\Laravel\BliptraceServiceProvider;
use CleaniqueCoders\ArtisanRunner\Livewire\CommandRunner;
use DateInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Features;
use Laravel\Passport\Bridge\AuthCodeRepository;
use Laravel\Passport\Bridge\RefreshTokenRepository;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(HostResolver::class, DnsHostResolver::class);

        // Just before bliptrace/laravel boots: it reads bliptrace.enabled and the breadcrumb
        // toggles in its own boot(), so the UI values must already be in place. Not an app
        // booting() callback: Eloquent (which the settings read) is not ready until the
        // framework providers have booted. apply() never throws, and falls back to env.
        $this->app->getProvider(BliptraceServiceProvider::class)?->booting(fn () => BliptraceSettings::apply());

        // Passport's own sign-in grant (codes last 10 minutes), plus `localhost` on any port.
        $this->app->extend(AuthorizationServer::class, function (AuthorizationServer $server, Application $app): AuthorizationServer {
            $grant = new LocalhostAuthCodeGrant($app->make(AuthCodeRepository::class), $app->make(RefreshTokenRepository::class), new DateInterval('PT10M'));
            $grant->setRefreshTokenTTL(Passport::refreshTokensExpireIn());
            $server->enableGrantType($grant, Passport::tokensExpireIn());

            return $server;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Outside production, fail loudly on two silent Eloquent bugs: N+1 lazy loads, and
        // mass-assigned columns that are not #[Fillable] (dropped without a word — e.g.
        // email_verified_at). Not preventAccessingMissingAttributes(): a model built by
        // create()/factories lacks DB-defaulted columns until refreshed, which only adds noise.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        Password::defaults(function () {
            $config = config('security.password');

            $rule = Password::min($config['min_length'] ?? 12);

            if ($config['require_mixed_case'] ?? true) {
                $rule->mixedCase();
            }
            if ($config['require_numbers'] ?? true) {
                $rule->numbers();
            }
            if ($config['require_symbols'] ?? true) {
                $rule->symbols();
            }
            if ($config['require_uncompromised'] ?? true) {
                $rule->uncompromised();
            }

            return $rule;
        });

        // Public sign-up (App\Http\Middleware\GuardRegistration): per IP and per email.
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perHour((int) config('fortify.registration.per_ip_per_hour'))->by('ip:'.$request->ip()),
            Limit::perDay((int) config('fortify.registration.per_ip_per_day'))->by('ip-day:'.$request->ip()),
            Limit::perHour((int) config('fortify.registration.per_email_per_hour'))->by('email:'.sha1(Str::lower(trim((string) $request->input('email'))))),
        ]);

        $this->applyDatabaseSettings();
        $this->registerVendorLivewireNamespaces();
        $this->app->booted(fn () => $this->guardMcpRoutes());
    }

    /**
     * The MCP and OAuth routes come from packages, so their extra middleware is added here.
     * Runs while routes are cached too (route:cache boots the app), so the cache includes it.
     */
    private function guardMcpRoutes(): void
    {
        $routes = Route::getRoutes();
        $routes->refreshNameLookups();

        // Anyone may register an OAuth client, so limit how often.
        $routes->getByName('mcp.oauth.register')?->middleware('throttle:30,1');
        $routes->getByName('passport.authorizations.authorize')?->middleware(AlwaysAskOAuthConsent::class);
        $routes->getByName('mcp-kit.tasks')?->middleware(EnsureUserIsNotSuspended::class);
    }

    /**
     * Workaround for cleaniquecoders/laravel-artisan-runner <= 1.2.x on Livewire 4:
     * the package checks method_exists() on the Livewire FACADE (always false for
     * __callStatic-proxied methods), so it falls back to Livewire::component()
     * with a `::` name — which Livewire 4 never resolves. Registering the
     * namespace here makes `artisan-runner::command-runner` resolvable.
     * Remove once the package fixes the facade check upstream.
     */
    private function registerVendorLivewireNamespaces(): void
    {
        if (! class_exists(CommandRunner::class)) {
            return;
        }

        Livewire::addNamespace(
            namespace: 'artisan-runner',
            classNamespace: 'CleaniqueCoders\\ArtisanRunner\\Livewire',
            classPath: base_path('vendor/cleaniquecoders/laravel-artisan-runner/src/Livewire'),
            classViewPath: base_path('vendor/cleaniquecoders/laravel-artisan-runner/resources/views/livewire'),
        );
    }

    /**
     * Override config values with Spatie Settings from the database.
     */
    private function applyDatabaseSettings(): void
    {
        try {
            $general = app(GeneralSettings::class);
            config(['app.name' => $general->site_name]);

            // Admin-editable timezone. config() alone doesn't re-apply once the
            // framework has set the default during boot, so set it explicitly too.
            if ($general->timezone !== '' && in_array($general->timezone, timezone_identifiers_list(), true)) {
                config(['app.timezone' => $general->timezone]);
                date_default_timezone_set($general->timezone);
            }

            $auth = app(AuthenticationSettings::class);
            config(['admin.public_registration' => $auth->public_registration_enabled]);

            // When public registration is disabled, drop Fortify's registration
            // feature so its `register` / `register.store` routes are never
            // registered (this provider boots before the Fortify package
            // provider). The login view hides the "Sign up" link via
            // Route::has('register'), and direct POSTs 404.
            if (! $auth->public_registration_enabled) {
                config([
                    'fortify.features' => array_values(array_filter(
                        (array) config('fortify.features', []),
                        fn ($feature) => $feature !== Features::registration(),
                    )),
                ]);
            }

            $mail = app(MailSettings::class);
            config([
                'mail.default' => $mail->mailer,
                'mail.mailers.smtp.host' => $mail->host,
                'mail.mailers.smtp.port' => $mail->port,
                'mail.mailers.smtp.username' => $mail->username !== '' ? $mail->username : null,
                'mail.mailers.smtp.password' => $mail->password !== '' ? $mail->password : null,
                'mail.mailers.smtp.encryption' => $mail->encryption !== '' ? $mail->encryption : null,
                'mail.from.address' => $mail->from_address,
                'mail.from.name' => $mail->from_name,
                'mailhistory.tracking.open.enabled' => $mail->track_opens,
                'mailhistory.tracking.click.enabled' => $mail->track_clicks,
            ]);

            $notification = app(NotificationSettings::class);
            config([
                'notification.enabled' => $notification->enabled,
                'notification.default' => $notification->channels,
            ]);

            $seo = app(SeoSettings::class);
            config([
                'seo.meta.title' => $seo->meta_title,
                'seo.meta.description' => $seo->meta_description,
                'seo.meta.keywords' => $seo->meta_keywords,
                'seo.canonical' => $seo->canonical_enabled,
                'seo.og_image' => $seo->og_image,
                'seo.twitter_site' => $seo->twitter_site,
                'seo.google.analytics_id' => $seo->google_analytics_id,
                'seo.google.tag_manager_id' => $seo->google_tag_manager_id,
                'seo.google.site_verification' => $seo->google_site_verification,
                'seo.robots_txt' => $seo->robots_txt,
                'seo.organization.name' => $seo->organization_name,
                'seo.organization.logo' => $seo->organization_logo,
                'seo.organization.same_as' => $seo->organization_same_as,
            ]);
        } catch (\Throwable) {
            // Settings table may not exist yet (fresh install, migrations pending).
            // Silently fall back to .env / config defaults.
        }
    }
}
