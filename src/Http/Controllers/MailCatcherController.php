<?php

namespace VermontDevelopment\MailCatcher\Http\Controllers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use VermontDevelopment\MailCatcher\Models\CaughtMail;

class MailCatcherController extends Controller
{
    private const htmlPreviewCsp = "default-src 'none'; img-src 'self' data: https: http:; style-src 'unsafe-inline' https:; font-src data: https:; frame-ancestors 'self'; sandbox allow-popups allow-popups-to-escape-sandbox; form-action 'none'";

    public function index(Request $request): View
    {
        return view('mail-catcher::index', [
            'mails' => $this->paginatedMails($request),
            'latestId' => $this->latestMailId(),
            'unreadCount' => $this->unreadCount(),
            'totalCount' => CaughtMail::query()->count(),
            'search' => $this->searchTerm($request),
        ]);
    }

    public function rows(Request $request): View
    {
        return view('mail-catcher::partials.rows', [
            'mails' => $this->paginatedMails($request),
        ]);
    }

    public function latestId(): JsonResponse
    {
        return response()->json([
            'latestId' => $this->latestMailId(),
            'unreadCount' => $this->unreadCount(),
            'totalCount' => CaughtMail::query()->count(),
        ]);
    }

    public function show(CaughtMail $caughtMail): View
    {
        if (! $caughtMail->isRead()) {
            $caughtMail->forceFill(['read_at' => now()])->saveQuietly();
        }

        return view('mail-catcher::show', [
            'mail' => $caughtMail,
            // Counted after marking this mail as read
            'unreadCount' => $this->unreadCount(),
        ]);
    }

    public function html(CaughtMail $caughtMail): Response
    {
        abort_if($caughtMail->html_body === null, 404);

        return response($caughtMail->previewHtml(), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => self::htmlPreviewCsp,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function raw(CaughtMail $caughtMail): Response
    {
        return response($caughtMail->rawPreview(), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function eml(CaughtMail $caughtMail): StreamedResponse
    {
        $disk = CaughtMail::disk();
        abort_unless($disk->exists($caughtMail->rawPath()), 404);

        return $disk->download($caughtMail->rawPath(), $caughtMail->downloadFileName(), [
            'Content-Type' => 'message/rfc822',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function attachment(CaughtMail $caughtMail, int $index): StreamedResponse
    {
        $attachment = $caughtMail->attachment($index);
        $disk = CaughtMail::disk();
        abort_if($attachment === null || ! $disk->exists($caughtMail->attachmentPath($index)), 404);

        $fileName = CaughtMail::sanitizeFileName($attachment['fileName']);

        return $disk->download($caughtMail->attachmentPath($index), $fileName !== '' ? $fileName : 'attachment-'.$index, [
            'Content-Type' => $attachment['contentType'],
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function paginatedMails(Request $request): LengthAwarePaginator
    {
        $query = CaughtMail::query()
            // Bodies are not needed in the list
            ->select(['id', 'uuid', 'subject', 'from_addresses', 'to_addresses', 'cc_addresses', 'bcc_addresses', 'attachments', 'size', 'read_at', 'created_at'])
            ->orderByDesc('id');

        $query->search($this->searchTerm($request));

        return $query->paginate(min(500, max(1, (int) config('mail-catcher.perPage'))))->withQueryString();
    }

    private function searchTerm(Request $request): string
    {
        $search = $request->query('search');

        return is_string($search) ? trim($search) : '';
    }

    private function unreadCount(): int
    {
        return CaughtMail::query()->whereNull('read_at')->count();
    }

    private function latestMailId(): ?int
    {
        $latestId = CaughtMail::query()->max('id');

        return $latestId === null ? null : (int) $latestId;
    }
}
