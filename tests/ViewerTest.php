<?php

namespace VermontDevelopment\MailCatcher\Tests;

use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use VermontDevelopment\MailCatcher\Models\CaughtMail;

class ViewerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Gate::define('viewMailCatcher', fn ($user) => true);
        $this->actingAsUser();
    }

    public function testLatestIdReturnsNullOnEmptyTable(): void
    {
        $this->getJson('/mail-catcher/latest-id')->assertOk()->assertExactJson(['latestId' => null, 'unreadCount' => 0, 'totalCount' => 0]);
    }

    public function testLatestIdReturnsMaxId(): void
    {
        $this->sendTestMail();
        $last = $this->sendTestMail();

        $this->getJson('/mail-catcher/latest-id')->assertOk()->assertExactJson(['latestId' => $last->id, 'unreadCount' => 2, 'totalCount' => 2]);
    }

    public function testHtmlRouteSendsCspAndInlinesCidImages(): void
    {
        $caughtMail = $this->sendTestMail();

        $response = $this->get('/mail-catcher/'.$caughtMail->id.'/html')->assertOk();

        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('sandbox allow-popups', $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("form-action 'none'", $response->headers->get('Content-Security-Policy'));

        $content = $response->getContent();
        $this->assertStringContainsString('data:image/png;base64,'.base64_encode('PNGDATA'), $content);
        $this->assertStringNotContainsString('cid:', $content);

        // The mail script is only served inside this CSP-protected response
        $this->assertStringContainsString('<script>alert(1)</script>', $content);
        $this->get('/mail-catcher/'.$caughtMail->id)->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    public function testEmlDownload(): void
    {
        $caughtMail = $this->sendTestMail();

        $response = $this->get('/mail-catcher/'.$caughtMail->id.'/eml')->assertOk();

        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertSame(Storage::disk('local')->get($caughtMail->rawPath()), $response->streamedContent());
    }

    public function testAttachmentDownload(): void
    {
        $caughtMail = $this->sendTestMail();
        $pdf = collect($caughtMail->attachments)->firstWhere('contentType', 'application/pdf');

        $response = $this->get('/mail-catcher/'.$caughtMail->id.'/attachments/'.$pdf['index'])->assertOk();

        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('%PDF-1.4 fake pdf', $response->streamedContent());

        $this->get('/mail-catcher/'.$caughtMail->id.'/attachments/99')->assertNotFound();
    }

    public function testPruneDeletesOldRowsAndDirectoriesOnly(): void
    {
        $this->travelTo(Carbon::now()->subDays(20));
        $old = $this->sendTestMail();
        $this->travelBack();
        $new = $this->sendTestMail();

        $this->artisan('mail-catcher:prune')->assertExitCode(0);

        $disk = Storage::disk('local');
        $this->assertNull(CaughtMail::query()->find($old->id));
        $this->assertFalse($disk->exists($old->rawPath()));
        $this->assertSame([], $disk->allFiles($old->directoryPath()));

        $this->assertNotNull(CaughtMail::query()->find($new->id));
        $this->assertTrue($disk->exists($new->rawPath()));
    }

    public function testRawRouteReturnsPlainTextAndShowPageDoesNotInlineIt(): void
    {
        $caughtMail = $this->sendTestMail();

        $response = $this->get('/mail-catcher/'.$caughtMail->id.'/raw')->assertOk();
        $this->assertStringContainsString('text/plain', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Subject:', $response->getContent());

        $this->get('/mail-catcher/'.$caughtMail->id)->assertOk()->assertDontSee('Content-Type: multipart', false);
    }

    public function testPruneDeletesOnlyOldOrphanDirectories(): void
    {
        $disk = Storage::disk('local');
        $old = now()->subDays(20)->getTimestamp();

        $disk->put('mail-catcher/orphan-old/message.eml', 'x');
        touch($disk->path('mail-catcher/orphan-old/message.eml'), $old);
        $disk->put('mail-catcher/orphan-fresh/message.eml', 'x');

        $caughtMail = $this->sendTestMail();
        touch($disk->path($caughtMail->rawPath()), $old);

        $this->artisan('mail-catcher:prune')->expectsOutputToContain('1 orphan directories')->assertExitCode(0);

        $this->assertFalse($disk->exists('mail-catcher/orphan-old'));
        $this->assertTrue($disk->exists('mail-catcher/orphan-fresh/message.eml'));
        $this->assertTrue($disk->exists($caughtMail->rawPath()));
    }

    public function testIndexTitleAndTabIconShowUnreadCount(): void
    {
        $this->sendTestMail();
        $this->sendTestMail();
        $title = __('mail-catcher::mail-catcher.title');

        $this->get('/mail-catcher')->assertOk()
            ->assertSee('<title>(2) '.$title.'</title>', false)
            ->assertSee('data-icon-badge="2"', false);

        CaughtMail::query()->update(['read_at' => now()]);

        $this->get('/mail-catcher')->assertOk()
            ->assertSee('<title>'.$title.'</title>', false)
            ->assertSee('data-icon-badge=""', false);
    }

    public function testShowPageHasDotIconWithoutCountInTitle(): void
    {
        $opened = $this->sendTestMail();
        $this->sendTestMail();

        $response = $this->get('/mail-catcher/'.$opened->id)->assertOk()->assertSee('data-icon-badge="dot"', false);
        $this->assertStringNotContainsString('<title>(', $response->getContent());

        // Last unread mail opened: no dot
        CaughtMail::query()->where('id', '!=', $opened->id)->update(['read_at' => now()]);
        $this->get('/mail-catcher/'.$opened->id)->assertOk()->assertSee('data-icon-badge=""', false);
    }
}
