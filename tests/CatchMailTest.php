<?php

namespace VermontDevelopment\MailCatcher\Tests;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use VermontDevelopment\MailCatcher\Models\CaughtMail;
use VermontDevelopment\MailCatcher\Tests\Fixtures\SpyTransport;
use VermontDevelopment\MailCatcher\Tests\Fixtures\TestMail;

class CatchMailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SpyTransport::$sentCount = 0;
    }

    public function testSendingStoresRowAndFiles(): void
    {
        $caughtMail = $this->sendTestMail();
        $disk = Storage::disk('local');

        $this->assertSame(1, CaughtMail::query()->count());
        $this->assertSame('Objednávka č. 123', $caughtMail->subject);
        $this->assertTrue($disk->exists($caughtMail->rawPath()));
        $this->assertStringContainsString('Subject:', $disk->get($caughtMail->rawPath()));
        $this->assertSame(strlen($disk->get($caughtMail->rawPath())), $caughtMail->size);

        // One attachData file plus one embedded image
        $this->assertCount(2, $caughtMail->attachments);

        foreach ($caughtMail->attachments as $attachment) {
            $this->assertTrue($disk->exists($caughtMail->attachmentPath($attachment['index'])));
        }

        $pdf = collect($caughtMail->attachments)->firstWhere('contentType', 'application/pdf');
        $this->assertSame('faktúra 01/2026.pdf', $pdf['fileName']);
        $this->assertSame('%PDF-1.4 fake pdf', $disk->get($caughtMail->attachmentPath($pdf['index'])));

        $this->assertStringContainsString('Dobrý deň', $caughtMail->html_body);
        $this->assertStringContainsString('textová verzia', $caughtMail->text_body);
    }

    public function testAddressesAreStoredCorrectly(): void
    {
        $caughtMail = $this->sendTestMail();

        $this->assertSame(['jan@example.com', 'eva@example.com'], array_column($caughtMail->to_addresses, 'address'));
        $this->assertSame(['cc@example.com'], array_column($caughtMail->cc_addresses, 'address'));
        $this->assertSame(['secret@example.com'], array_column($caughtMail->bcc_addresses, 'address'));
        $this->assertSame(['support@vermont.test'], array_column($caughtMail->reply_to_addresses, 'address'));
        $this->assertSame([['address' => 'noreply@vermont.test', 'name' => 'Vermont Stage']], $caughtMail->from_addresses);
        $this->assertSame('Vermont Stage <noreply@vermont.test>', $caughtMail->formattedFrom());
    }

    public function testMailIsNotDeliveredThroughAnotherTransport(): void
    {
        $this->app['config']->set('mail.mailers.spy', ['transport' => 'spy']);
        Mail::extend('spy', fn () => new SpyTransport());

        $this->sendTestMail();

        $this->assertSame(0, SpyTransport::$sentCount);
        $this->assertSame(1, CaughtMail::query()->count());

        // Sanity check: the spy really counts when it is the mailer in use
        Mail::mailer('spy')->to('jan@example.com')->send(new TestMail());

        $this->assertSame(1, SpyTransport::$sentCount);
        $this->assertSame(1, CaughtMail::query()->count());
    }

    public function testLongSubjectIsCut(): void
    {
        Mail::raw('Body', fn ($message) => $message->to('jan@example.com')->subject(str_repeat('á', 1200)));

        $this->assertSame(998, mb_strlen(CaughtMail::query()->firstOrFail()->subject));
    }
}
