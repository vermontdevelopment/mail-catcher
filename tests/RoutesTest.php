<?php

namespace VermontDevelopment\MailCatcher\Tests;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use VermontDevelopment\MailCatcher\Models\CaughtMail;

class RoutesTest extends TestCase
{
    public function testGuestIsDenied(): void
    {
        $this->getJson('/mail-catcher')->assertUnauthorized();
        $this->getJson('/mail-catcher/latest-id')->assertUnauthorized();
    }

    public function testUserWithoutGateGets403(): void
    {
        Gate::define('viewMailCatcher', fn ($user) => false);

        $caughtMail = $this->sendTestMail();

        $this->actingAsUser();

        $this->get('/mail-catcher')->assertForbidden();
        $this->get('/mail-catcher/rows')->assertForbidden();
        $this->get('/mail-catcher/'.$caughtMail->id)->assertForbidden();
    }

    public function testUserWithGateSeesIndexShowAndRows(): void
    {
        Gate::define('viewMailCatcher', fn ($user) => true);
        $caughtMail = $this->sendTestMail();

        $this->actingAsUser();

        $this->get('/mail-catcher')->assertOk()->assertSee('Objednávka č. 123');
        $this->getJson('/mail-catcher/rows')->assertOk()->assertJsonPath('total', 1);
        $this->assertStringContainsString('Objednávka č. 123', $this->getJson('/mail-catcher/rows')->json('rows'));
        $this->get('/mail-catcher/'.$caughtMail->id)->assertOk()->assertSee('Objednávka č. 123');
    }

    public function testDefaultGateAllowsUsersInLocalEnvironment(): void
    {
        $this->actingAsUser();

        $this->get('/mail-catcher')->assertOk();
    }

    public function testRouteMiddlewareContainsWebAuthAndGate(): void
    {
        $middleware = Route::getRoutes()->getByName('mail-catcher.index')->gatherMiddleware();

        $this->assertContains('web', $middleware);
        $this->assertContains('auth', $middleware);
        $this->assertContains('can:viewMailCatcher', $middleware);
    }

    public function testDefaultMiddlewareConfigIsAuth(): void
    {
        $this->assertSame(['auth'], array_values(config('mail-catcher.middleware')));
    }

    public function testMiddlewareEnvIsParsedFromCommaSeparatedList(): void
    {
        putenv('MAIL_CATCHER_MIDDLEWARE=auth, verified ,');

        try {
            $config = require __DIR__.'/../config/mail-catcher.php';
        } finally {
            putenv('MAIL_CATCHER_MIDDLEWARE');
        }

        $this->assertSame(['auth', 'verified'], array_values($config['middleware']));
    }

    public function testActionRoutesReturn403WithoutGate(): void
    {
        Gate::define('viewMailCatcher', fn ($user) => false);
        $caughtMail = $this->sendTestMail();
        $this->actingAsUser();
        $this->withoutCsrf();

        foreach (['mark-read', 'mark-unread', 'delete', 'download', $caughtMail->id.'/mark-unread'] as $path) {
            $this->post('/mail-catcher/'.$path, ['ids' => [$caughtMail->id]])->assertForbidden();
        }

        $this->delete('/mail-catcher/'.$caughtMail->id)->assertForbidden();
        $this->assertSame(1, CaughtMail::query()->count());
    }
}
