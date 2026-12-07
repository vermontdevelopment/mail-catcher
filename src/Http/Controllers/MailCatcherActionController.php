<?php

namespace VermontDevelopment\MailCatcher\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use VermontDevelopment\MailCatcher\Models\CaughtMail;
use Throwable;
use ZipArchive;

class MailCatcherActionController extends Controller
{
    private const chunkSize = 1000;

    private const filterRules = [
        'search' => ['nullable', 'string'],
        'unread' => ['nullable', 'boolean'],
        'body' => ['nullable', 'boolean'],
    ];

    public function markRead(Request $request): RedirectResponse
    {
        $ids = $this->selectedIds($request);

        if ($ids === null) {
            return $this->noSelection();
        }

        $count = $this->updateReadAt($ids, now(), $request);

        return $this->backWithSuccess('markedRead', $count);
    }

    public function markUnread(Request $request): RedirectResponse
    {
        $ids = $this->selectedIds($request, allowAll: false);

        if ($ids === null) {
            return $this->noSelection();
        }

        $count = $this->updateReadAt($ids, null, $request);

        return $this->backWithSuccess('markedUnread', $count);
    }

    public function destroyMany(Request $request): RedirectResponse
    {
        if ($this->requestedAll($request)) {
            // Mails caught after this point are never touched
            $maxId = CaughtMail::query()->max('id');
            $count = $maxId === null ? 0 : $this->deleteEach($this->scopedQuery($request)->where('id', '<=', $maxId));

            return $this->backWithSuccess('deleted', $count);
        }

        $ids = $this->selectedIds($request, allowAll: false);

        if ($ids === null) {
            return $this->noSelection();
        }

        $count = 0;

        foreach (array_chunk($ids, self::chunkSize) as $chunk) {
            $count += $this->deleteEach(CaughtMail::query()->whereIn('id', $chunk));
        }

        return $this->backWithSuccess('deleted', $count);
    }

    public function download(Request $request): RedirectResponse|BinaryFileResponse
    {
        $ids = $this->selectedIds($request, allowAll: false);

        if ($ids === null) {
            return $this->noSelection();
        }

        // ZIP is built on disk, never in memory
        $zipPath = tempnam(sys_get_temp_dir(), 'mail-catcher-zip-');
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($zipPath);

            return $this->backWithError(trans('mail-catcher::mail-catcher.zipFailed'));
        }

        $disk = CaughtMail::disk();
        $tempFiles = [];

        try {
            foreach (array_chunk($ids, self::chunkSize) as $chunk) {
                foreach (CaughtMail::query()->select(['id', 'uuid', 'subject'])->whereIn('id', $chunk)->orderBy('id')->get() as $caughtMail) {
                    $stream = $disk->exists($caughtMail->rawPath()) ? $disk->readStream($caughtMail->rawPath()) : null;

                    // Missing .eml file is skipped
                    if (! is_resource($stream)) {
                        continue;
                    }

                    $tempFile = tempnam(sys_get_temp_dir(), 'mail-catcher-eml-');
                    $tempFiles[] = $tempFile;
                    $target = fopen($tempFile, 'wb');
                    stream_copy_to_stream($stream, $target);
                    fclose($target);
                    fclose($stream);

                    $zip->addFile($tempFile, $caughtMail->id.'_'.$caughtMail->downloadFileName());
                }
            }

            $entryCount = $zip->count();
            $zip->close();
        } catch (Throwable $exception) {
            @unlink($zipPath);

            throw $exception;
        } finally {
            foreach ($tempFiles as $tempFile) {
                @unlink($tempFile);
            }
        }

        if ($entryCount === 0) {
            @unlink($zipPath);

            return $this->backWithError(trans('mail-catcher::mail-catcher.zipEmpty'));
        }

        return response()
            ->download($zipPath, 'mail-catcher-'.now()->format('Ymd-His').'.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    public function markOneUnread(Request $request, CaughtMail $caughtMail): RedirectResponse
    {
        $caughtMail->forceFill(['read_at' => null])->saveQuietly();

        return $this->toList($request)
            ->with('mailCatcherSuccess', trans_choice('mail-catcher::mail-catcher.markedUnread', 1));
    }

    public function destroy(Request $request, CaughtMail $caughtMail): RedirectResponse
    {
        $caughtMail->delete();

        return $this->toList($request)
            ->with('mailCatcherSuccess', trans_choice('mail-catcher::mail-catcher.deleted', 1));
    }

    /**
     * Back to the list with the filters and page the detail was opened from.
     */
    private function toList(Request $request): RedirectResponse
    {
        $request->validate(self::filterRules + ['page' => ['nullable', 'integer', 'min:1']]);

        $page = $request->filled('page') ? (int) $request->input('page') : null;

        return redirect()->route('mail-catcher.index', CaughtMail::listQuery(CaughtMail::listFilters($request), $page));
    }

    /**
     * Validated ids, or null when nothing is selected. With "all" (when allowed) returns [] meaning every mail.
     *
     * @return int[]|null
     */
    private function selectedIds(Request $request, bool $allowAll = true): ?array
    {
        $request->validate([
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer'],
        ] + self::filterRules);

        if ($allowAll && $this->requestedAll($request)) {
            return [];
        }

        $ids = array_values(array_unique(array_map('intval', (array) $request->input('ids', []))));

        return $ids === [] ? null : $ids;
    }

    private function requestedAll(Request $request): bool
    {
        return $request->boolean('all');
    }

    private function scopedQuery(Request $request): Builder
    {
        $request->validate(self::filterRules);

        return CaughtMail::query()->filter(CaughtMail::listFilters($request));
    }

    /**
     * Deletes model by model so the deleted event removes the files; returns the number of deleted mails.
     */
    private function deleteEach(Builder $query): int
    {
        $count = 0;

        $query->select(['id', 'uuid'])->chunkById(self::chunkSize, function ($caughtMails) use (&$count) {
            foreach ($caughtMails as $caughtMail) {
                $caughtMail->delete();
                $count++;
            }
        });

        return $count;
    }

    /**
     * Sets read_at on the given ids, or on all mails matching the active filters when ids is empty.
     * Only rows in the opposite state are touched, so the count means "really changed".
     *
     * @param  int[]  $ids
     */
    private function updateReadAt(array $ids, $readAt, Request $request): int
    {
        $apply = fn (Builder $query) => $readAt !== null
            ? $query->whereNull('read_at')->update(['read_at' => $readAt])
            : $query->whereNotNull('read_at')->update(['read_at' => $readAt]);

        if ($ids === []) {
            return $apply($this->scopedQuery($request));
        }

        $count = 0;

        foreach (array_chunk($ids, self::chunkSize) as $chunk) {
            $count += $apply(CaughtMail::query()->whereIn('id', $chunk));
        }

        return $count;
    }

    private function backWithSuccess(string $messageKey, int $count): RedirectResponse
    {
        return $this->back()->with('mailCatcherSuccess', trans_choice('mail-catcher::mail-catcher.'.$messageKey, $count));
    }

    private function backWithError(string $message): RedirectResponse
    {
        return $this->back()->with('mailCatcherError', $message);
    }

    private function noSelection(): RedirectResponse
    {
        return $this->backWithError(trans('mail-catcher::mail-catcher.noSelection'));
    }

    private function back(): RedirectResponse
    {
        // Keeps search/page query of the list the user came from
        return redirect()->to(url()->previous(route('mail-catcher.index')));
    }
}
