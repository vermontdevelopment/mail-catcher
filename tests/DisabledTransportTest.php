<?php

namespace VermontDevelopment\MailCatcher\Tests;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use VermontDevelopment\MailCatcher\Tests\Fixtures\TestMail;

class DisabledTransportTest extends TestCase
{
    protected bool $catcherEnabled = false;

    public function testTransportIsNotRegisteredWhenDisabled(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported mail transport [catcher]');

        Mail::mailer('catcher')->to('jan@example.com')->send(new TestMail());
    }

    public function testRoutesAreNotRegisteredWhenDisabled(): void
    {
        $this->assertFalse(Route::has('mail-catcher.index'));
        $this->get('/mail-catcher')->assertNotFound();
    }
}
