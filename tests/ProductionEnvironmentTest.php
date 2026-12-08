<?php

namespace VermontDevelopment\MailCatcher\Tests;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use VermontDevelopment\MailCatcher\Tests\Fixtures\TestMail;

class ProductionEnvironmentTest extends TestCase
{
    protected string $environment = 'production';

    // No DB needed; L9 migrate would ask for confirmation in production
    public function refreshDatabase()
    {
    }

    public function testTransportIsNotRegisteredInProductionEvenWithCatcherMailer(): void
    {
        try {
            Mail::mailer('catcher')->to('jan@example.com')->send(new TestMail());
            $this->fail('Sending through the catcher mailer must fail in production.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Unsupported mail transport [catcher]', $exception->getMessage());
        }
    }

    public function testRoutesAreNotRegisteredInProductionEvenWithCatcherMailer(): void
    {
        $this->assertFalse(Route::has('mail-catcher.index'));
    }
}
