<?php

namespace VermontDevelopment\MailCatcher\Tests;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use VermontDevelopment\MailCatcher\Models\CaughtMail;
use ZipArchive;

class ActionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Gate::define('viewMailCatcher', fn ($user) => true);
        $this->actingAsUser();
        $this->withoutCsrf();
    }

    public function testShowSetsReadAt(): void
    {
        $caughtMail = $this->sendTestMail();
        $this->assertFalse($caughtMail->isRead());

        $this->get('/mail-catcher/'.$caughtMail->id)->assertOk();

        $this->assertTrue($caughtMail->fresh()->isRead());
    }

    public function testMarkReadAndUnreadSelected(): void
    {
        $first = $this->sendTestMail();
        $second = $this->sendTestMail();

        $this->post('/mail-catcher/mark-read', ['ids' => [$first->id]])->assertRedirect();
        $this->assertTrue($first->fresh()->isRead());
        $this->assertFalse($second->fresh()->isRead());

        $this->post('/mail-catcher/mark-unread', ['ids' => [$first->id]])->assertRedirect();
        $this->assertFalse($first->fresh()->isRead());
    }

    public function testMarkAllRead(): void
    {
        $this->sendTestMail();
        $this->sendTestMail();

        $this->post('/mail-catcher/mark-read', ['all' => 1])->assertRedirect();

        $this->assertSame(0, CaughtMail::query()->whereNull('read_at')->count());
    }

    public function testDeleteSelectedRemovesRowsAndDirectories(): void
    {
        $first = $this->sendTestMail();
        $second = $this->sendTestMail();
        $disk = Storage::disk('local');

        $this->post('/mail-catcher/delete', ['ids' => [$first->id]])
            ->assertRedirect()
            ->assertSessionHas('mailCatcherSuccess');

        $this->assertNull(CaughtMail::query()->find($first->id));
        $this->assertFalse($disk->exists($first->directoryPath()));
        $this->assertNotNull(CaughtMail::query()->find($second->id));
        $this->assertTrue($disk->exists($second->rawPath()));
    }

    public function testDeleteAllRemovesAllMailsAndFiles(): void
    {
        $this->sendTestMail();
        $this->sendTestMail();
        $disk = Storage::disk('local');

        $this->post('/mail-catcher/delete', ['all' => 1])->assertRedirect();

        $this->assertSame(0, CaughtMail::query()->count());
        $this->assertSame([], $disk->allFiles('mail-catcher'));
    }

    public function testDeleteAllKeepsMailCaughtDuringDeletion(): void
    {
        $first = $this->sendTestMail();
        $second = $this->sendTestMail();
        $lateMail = null;

        CaughtMail::deleted(function () use (&$lateMail) {
            if ($lateMail === null) {
                $lateMail = $this->sendTestMail();
            }
        });

        $this->post('/mail-catcher/delete', ['all' => 1])->assertRedirect();

        $disk = Storage::disk('local');
        $this->assertNotNull($lateMail);
        $this->assertNotNull(CaughtMail::query()->find($lateMail->id));
        $this->assertTrue($disk->exists($lateMail->rawPath()));
        $this->assertNull(CaughtMail::query()->find($first->id));
        $this->assertNull(CaughtMail::query()->find($second->id));
        $this->assertFalse($disk->exists($first->directoryPath()));
        $this->assertFalse($disk->exists($second->directoryPath()));
    }

    public function testDeleteAllWithSearchDeletesOnlyMatches(): void
    {
        $kept = $this->sendTestMail();
        $found = CaughtMail::query()->create($this->mailAttributes('Faktúra 77', 'zoznam@firma.sk'));

        $this->post('/mail-catcher/delete', ['all' => 1, 'search' => 'faktúra'])->assertRedirect();

        $this->assertNull(CaughtMail::query()->find($found->id));
        $this->assertNotNull(CaughtMail::query()->find($kept->id));
    }

    public function testMarkAllReadWithSearchMarksOnlyMatches(): void
    {
        $other = $this->sendTestMail();
        $found = CaughtMail::query()->create($this->mailAttributes('Faktúra 77', 'zoznam@firma.sk'));

        $this->post('/mail-catcher/mark-read', ['all' => 1, 'search' => 'faktúra'])->assertRedirect();

        $this->assertTrue($found->fresh()->isRead());
        $this->assertFalse($other->fresh()->isRead());
    }

    public function testDeleteAllRefusesEmptyDirectoryConfig(): void
    {
        $this->sendTestMail();
        $disk = Storage::disk('local');
        $disk->put('exports/keep.txt', 'project file');
        config()->set('mail-catcher.directory', '/');

        $this->post('/mail-catcher/delete', ['all' => 1])->assertStatus(500);

        $this->assertTrue($disk->exists('exports/keep.txt'));
        $this->assertSame(1, CaughtMail::query()->count());
    }

    public function testSingleDeleteAndMarkOneUnreadFromDetail(): void
    {
        $caughtMail = $this->sendTestMail();
        $this->get('/mail-catcher/'.$caughtMail->id)->assertOk();

        $this->post('/mail-catcher/'.$caughtMail->id.'/mark-unread')->assertRedirect(route('mail-catcher.index'));
        $this->assertFalse($caughtMail->fresh()->isRead());

        $this->delete('/mail-catcher/'.$caughtMail->id)->assertRedirect(route('mail-catcher.index'));
        $this->assertNull(CaughtMail::query()->find($caughtMail->id));
        $this->assertFalse(Storage::disk('local')->exists($caughtMail->directoryPath()));
    }

    public function testZipContainsEmlEntriesAndSkipsMissingFiles(): void
    {
        $first = $this->sendTestMail();
        $second = $this->sendTestMail();
        $missing = $this->sendTestMail();
        Storage::disk('local')->delete($missing->rawPath());

        $response = $this->post('/mail-catcher/download', ['ids' => [$first->id, $second->id, $missing->id]])->assertOk();

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }

        $this->assertSame([$first->id.'_'.$first->downloadFileName(), $second->id.'_'.$second->downloadFileName()], $names);
        $this->assertSame(Storage::disk('local')->get($first->rawPath()), $zip->getFromIndex(0));
        $zip->close();
    }

    public function testZipWithOnlyMissingFilesRedirectsWithError(): void
    {
        $caughtMail = $this->sendTestMail();
        Storage::disk('local')->delete($caughtMail->rawPath());

        $this->post('/mail-catcher/download', ['ids' => [$caughtMail->id]])
            ->assertRedirect()
            ->assertSessionHas('mailCatcherError');
    }

    public function testEmptySelectionRedirectsWithError(): void
    {
        $this->sendTestMail();

        foreach (['mark-read', 'mark-unread', 'delete', 'download'] as $path) {
            $this->post('/mail-catcher/'.$path)->assertRedirect()->assertSessionHas('mailCatcherError');
        }

        $this->assertSame(1, CaughtMail::query()->count());
    }

    public function testNonIntegerIdsAreRejected(): void
    {
        $this->sendTestMail();

        $this->post('/mail-catcher/delete', ['ids' => ['abc']])->assertSessionHasErrors('ids.0');
        $this->assertSame(1, CaughtMail::query()->count());
    }

    public function testSearchFiltersBySubjectAndRecipient(): void
    {
        $this->sendTestMail();
        CaughtMail::query()->create($this->mailAttributes('Faktúra 77', 'zoznam@firma.sk'));

        $this->get('/mail-catcher?search=faktúra')->assertOk()->assertSee('Faktúra 77')->assertDontSee('Objednávka č. 123');
        $this->get('/mail-catcher?search=EVA@example')->assertOk()->assertSee('Objednávka č. 123')->assertDontSee('Faktúra 77');
        $rows = $this->getJson('/mail-catcher/rows?search=zoznam@')->assertOk()->json('rows');
        $this->assertStringContainsString('Faktúra 77', $rows);
        $this->assertStringNotContainsString('Objednávka č. 123', $rows);
    }

    public function testSearchEscapesLikeWildcards(): void
    {
        $this->sendTestMail();

        $this->get('/mail-catcher?search=%25')->assertOk()->assertDontSee('Objednávka č. 123');
        $this->get('/mail-catcher?search=_')->assertOk()->assertDontSee('Objednávka č. 123');
    }

    public function testLatestIdReturnsUnreadCount(): void
    {
        $first = $this->sendTestMail();
        $this->sendTestMail();
        $first->forceFill(['read_at' => now()])->save();

        $this->getJson('/mail-catcher/latest-id')->assertOk()->assertJsonPath('unreadCount', 1);
    }

    private function mailAttributes(string $subject, string $to): array
    {
        return [
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'subject' => $subject,
            'from_addresses' => [['address' => 'a@b.test', 'name' => '']],
            'to_addresses' => [['address' => $to, 'name' => '']],
            'size' => 10,
        ];
    }
}
