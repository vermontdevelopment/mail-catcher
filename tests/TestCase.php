<?php

namespace VermontDevelopment\MailCatcher\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\TestCase as Orchestra;
use VermontDevelopment\MailCatcher\MailCatcherServiceProvider;
use VermontDevelopment\MailCatcher\Models\CaughtMail;
use VermontDevelopment\MailCatcher\Tests\Fixtures\TestMail;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    // Overridden by test classes that need a different boot setup
    protected string $environment = 'local';

    protected bool $catcherEnabled = true;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    protected function getPackageProviders($app)
    {
        return [MailCatcherServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['env'] = $this->environment;
        $app['config']->set('mail-catcher.enabled', $this->catcherEnabled);
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('mail.default', 'catcher');
        $app['config']->set('database.default', 'testing');
        $app['view']->addLocation(__DIR__.'/Fixtures/views');
    }

    protected function sendTestMail(): CaughtMail
    {
        Mail::to(['jan@example.com', 'eva@example.com'])
            ->cc('cc@example.com')
            ->bcc('secret@example.com')
            ->send(new TestMail());

        return CaughtMail::query()->latest('id')->firstOrFail();
    }

    protected function actingAsUser(): self
    {
        return $this->actingAs((new User())->forceFill(['id' => 1]));
    }

    protected function withoutCsrf(): self
    {
        // Environment is not "testing", so the framework does not skip CSRF; the middleware class differs per version
        foreach ([
            'Orchestra\\Testbench\\Http\\Middleware\\PreventRequestForgery',
            'Orchestra\\Testbench\\Http\\Middleware\\VerifyCsrfToken',
            'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery',
            'Illuminate\\Foundation\\Http\\Middleware\\VerifyCsrfToken',
        ] as $middleware) {
            if (class_exists($middleware)) {
                $this->withoutMiddleware($middleware);
            }
        }

        return $this;
    }
}
