<?php

namespace VermontDevelopment\MailCatcher;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use VermontDevelopment\MailCatcher\Console\PruneCommand;
use VermontDevelopment\MailCatcher\Transport\CatcherTransport;

class MailCatcherServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/mail-catcher.php', 'mail-catcher');

        // Mailer entry is always present, so MAIL_MAILER=catcher without a registered
        // transport fails with "Unsupported mail transport [catcher]"
        if (! $this->app['config']->has('mail.mailers.catcher')) {
            $this->app['config']->set('mail.mailers.catcher', ['transport' => 'catcher']);
        }
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'mail-catcher');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'mail-catcher');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([PruneCommand::class]);
            $this->registerPublishing();
        }

        $this->defineGate();

        // Production safety: no routes, schedule or transport outside the allowed environments,
        // and nothing at all unless the app actually sends through the catcher
        if (! $this->isActive()) {
            return;
        }

        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->schedulePrune();
        $this->registerTransport();
    }

    private function isActive(): bool
    {
        return $this->app['config']->get('mail.default') === 'catcher'
            && $this->app->environment((array) $this->app['config']->get('mail-catcher.environments'));
    }

    private function registerTransport(): void
    {
        $this->callAfterResolving('mail.manager', function (MailManager $mailManager) {
            $mailManager->extend('catcher', fn () => new CatcherTransport());
        });
    }

    private function schedulePrune(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('mail-catcher:prune')->daily();
        });
    }

    private function defineGate(): void
    {
        if (Gate::has('viewMailCatcher')) {
            return;
        }

        // Same default as Horizon: local only, projects override in their AuthServiceProvider
        Gate::define('viewMailCatcher', fn ($user) => $this->app->environment('local'));
    }

    private function registerPublishing(): void
    {
        $this->publishes([
            __DIR__.'/../config/mail-catcher.php' => config_path('mail-catcher.php'),
        ], 'mail-catcher-config');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/mail-catcher'),
        ], 'mail-catcher-views');

        $this->publishes([
            __DIR__.'/../resources/lang' => $this->app->langPath('vendor/mail-catcher'),
        ], 'mail-catcher-lang');

        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'mail-catcher-migrations');
    }
}
