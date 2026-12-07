<?php

namespace VermontDevelopment\MailCatcher\Tests;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use VermontDevelopment\MailCatcher\Models\CaughtMail;

class ListFeaturesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Gate::define('viewMailCatcher', fn ($user) => true);
        $this->actingAsUser();
        $this->withoutCsrf();
    }

    public function testUnreadFilterShowsOnlyUnreadMails(): void
    {
        $this->createMail('Prečítaný mail', ['read_at' => now()]);
        $this->createMail('Nový mail');

        $this->get('/mail-catcher?unread=1')->assertOk()->assertSee('Nový mail')->assertDontSee('Prečítaný mail');
        $this->get('/mail-catcher')->assertOk()->assertSee('Nový mail')->assertSee('Prečítaný mail');
    }

    public function testBodySearchFindsWordOnlyInHtmlBodyWhenEnabled(): void
    {
        $this->createMail('Bez slova v predmete', ['html_body' => '<p>zebra</p>']);

        $this->get('/mail-catcher?search=zebra')->assertOk()->assertDontSee('Bez slova v predmete');
        $this->get('/mail-catcher?search=zebra&body=1')->assertOk()->assertSee('Bez slova v predmete');
    }

    public function testAllActionsRespectUnreadFilter(): void
    {
        $read = $this->createMail('Prečítaný', ['read_at' => now()]);
        $unread = $this->createMail('Neprečítaný');

        $this->post('/mail-catcher/delete', ['all' => 1, 'unread' => 1])->assertRedirect();

        $this->assertNotNull(CaughtMail::query()->find($read->id));
        $this->assertNull(CaughtMail::query()->find($unread->id));
    }

    public function testShowKeepsListQueryInLinksAndForms(): void
    {
        $mail = $this->createMail('Faktúra');
        $query = ['search' => 'fakt', 'unread' => 1, 'page' => 2];
        $backUrl = route('mail-catcher.index', $query);

        $response = $this->get('/mail-catcher/'.$mail->id.'?'.http_build_query($query))->assertOk()->assertSee($backUrl);

        $this->assertSame(2, substr_count($response->getContent(), 'name="page" value="2"'));
        $this->assertSame(2, substr_count($response->getContent(), 'name="search" value="fakt"'));
    }

    public function testMarkOneUnreadAndDestroyRedirectToListWithFilters(): void
    {
        $mail = $this->createMail('Faktúra');
        $other = $this->createMail('Faktúra druhá');
        $expected = route('mail-catcher.index', ['search' => 'fakt', 'unread' => 1, 'page' => 2]);
        $input = ['search' => 'fakt', 'unread' => 1, 'page' => 2];

        $this->post('/mail-catcher/'.$mail->id.'/mark-unread', $input)->assertRedirect($expected);
        $this->delete('/mail-catcher/'.$other->id, $input)->assertRedirect($expected);
        $this->assertNull(CaughtMail::query()->find($other->id));

        $this->post('/mail-catcher/'.$mail->id.'/mark-unread', ['page' => 0])->assertSessionHasErrors('page');
    }

    public function testShowComputesNewerAndOlderNeighbours(): void
    {
        $first = $this->createMail('Alfa 1');
        $middle = $this->createMail('Beta');
        $last = $this->createMail('Alfa 2');

        $response = $this->get('/mail-catcher/'.$middle->id)->assertOk();
        $response->assertSee(route('mail-catcher.show', $last))->assertSee(route('mail-catcher.show', $first));

        // With a search the non-matching mail is skipped
        $response = $this->get('/mail-catcher/'.$first->id.'?search=alfa')->assertOk();
        $response->assertSee(route('mail-catcher.show', ['caughtMail' => $last->id, 'search' => 'alfa']));
        $this->assertSame(1, substr_count($response->getContent(), 'button disabled'));
        $response->assertDontSee(route('mail-catcher.show', $middle));
    }

    public function testAttachmentOpenServesAllowlistedTypeInline(): void
    {
        $caughtMail = $this->sendTestMail();
        $pdf = collect($caughtMail->attachments)->firstWhere('contentType', 'application/pdf');

        $response = $this->get('/mail-catcher/'.$caughtMail->id.'/attachments/'.$pdf['index'].'/open')->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->get('/mail-catcher/'.$caughtMail->id)->assertSee('/attachments/'.$pdf['index'].'/open');
    }

    public function testAttachmentOpenRefusesNonAllowlistedType(): void
    {
        $caughtMail = $this->createMail('S prílohou', ['attachments' => [[
            'index' => 0, 'fileName' => 'page.html', 'contentType' => 'text/html', 'size' => 3, 'isInline' => false, 'contentId' => null,
        ]]]);
        Storage::disk('local')->put($caughtMail->attachmentPath(0), '<b>');

        $this->get('/mail-catcher/'.$caughtMail->id.'/attachments/0/open')->assertNotFound();
        $this->get('/mail-catcher/'.$caughtMail->id.'/attachments/0')->assertOk();
        $this->get('/mail-catcher/'.$caughtMail->id)->assertDontSee('/attachments/0/open');
    }

    public function testRowsReturnsJsonWithRowsPaginationAndTotal(): void
    {
        config()->set('mail-catcher.perPage', 1);
        $this->createMail('Prvý');
        $this->createMail('Druhý');

        $response = $this->getJson('/mail-catcher/rows?search=r')->assertOk()->assertJsonStructure(['rows', 'pagination', 'total']);

        $this->assertSame(2, $response->json('total'));
        $this->assertStringContainsString('class="pagination"', $response->json('pagination'));
        $this->assertStringContainsString(route('mail-catcher.index'), $response->json('pagination'));
    }

    public function testTextTabHintForMailWithoutTextPart(): void
    {
        $mail = $this->createMail('Iba HTML', ['html_body' => '<p>x</p>']);

        $this->get('/mail-catcher/'.$mail->id)->assertOk()
            ->assertSee(__('mail-catcher::mail-catcher.noTextBodyHint'))
            ->assertSee(__('mail-catcher::mail-catcher.noTextBody'));
    }

    private function createMail(string $subject, array $extra = []): CaughtMail
    {
        return CaughtMail::query()->create($extra + [
            'uuid' => (string) Str::uuid(),
            'subject' => $subject,
            'from_addresses' => [['address' => 'a@b.test', 'name' => '']],
            'to_addresses' => [['address' => 'to@b.test', 'name' => '']],
            'size' => 10,
        ]);
    }
}
