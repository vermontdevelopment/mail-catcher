<?php

namespace VermontDevelopment\MailCatcher\Tests;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use VermontDevelopment\MailCatcher\Tests\Fixtures\TestMail;

class OtherMailerTest extends TestCase
{
    // App sends through another mailer: the package stays inactive
    protected string $defaultMailer = 'array';

    public function testTransportIsNotRegisteredWhenDefaultMailerIsNotCatcher(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported mail transport [catcher]');

        Mail::mailer('catcher')->to('jan@example.com')->send(new TestMail());
    }

    public function testRoutesAreNotRegisteredWhenDefaultMailerIsNotCatcher(): void
    {
        $this->assertFalse(Route::has('mail-catcher.index'));
        $this->get('/mail-catcher')->assertNotFound();
    }

    public function testMailsAreNotCaughtWhenDefaultMailerIsNotCatcher(): void
    {
        Mail::to('jan@example.com')->send(new TestMail());

        $this->assertSame(0, \VermontDevelopment\MailCatcher\Models\CaughtMail::query()->count());
    }
}
