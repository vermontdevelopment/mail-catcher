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
        $filters = CaughtMail::listFilters($request);
        $mails = $this->paginatedMails($request, $filters);

        return view('mail-catcher::index', [
            'mails' => $mails,
            'latestId' => $this->latestMailId(),
            'unreadCount' => $this->unreadCount(),
            'totalCount' => CaughtMail::query()->count(),
            'filters' => $filters,
            'hasFilters' => CaughtMail::hasActiveFilters($filters),
            'listQuery' => CaughtMail::listQuery($filters, $mails->currentPage()),
        ]);
    }

    public function rows(Request $request): JsonResponse
    {
        $filters = CaughtMail::listFilters($request);
        $mails = $this->paginatedMails($request, $filters);

        return response()->json([
            'rows' => view('mail-catcher::partials.rows', [
                'mails' => $mails,
                'listQuery' => CaughtMail::listQuery($filters, $mails->currentPage()),
            ])->render(),
            'pagination' => $mails->hasPages() ? view('mail-catcher::partials.pagination', ['mails' => $mails])->render() : '',
            'total' => $mails->total(),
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

    public function show(Request $request, CaughtMail $caughtMail): View
    {
        if (! $caughtMail->isRead()) {
            $caughtMail->forceFill(['read_at' => now()])->saveQuietly();
        }

        $filters = CaughtMail::listFilters($request);
        $page = max(1, (int) $request->query('page', 1));

        // Neighbours inside the same filters; ids grow with time, so newer = bigger id
        $newerId = CaughtMail::query()->filter($filters)->where('id', '>', $caughtMail->id)->min('id');
        $olderId = CaughtMail::query()->filter($filters)->where('id', '<', $caughtMail->id)->max('id');

        return view('mail-catcher::show', [
            'mail' => $caughtMail,
            // Counted after marking this mail as read
            'unreadCount' => $this->unreadCount(),
            'listQuery' => CaughtMail::listQuery($filters, $page),
            'newerId' => $newerId === null ? null : (int) $newerId,
            'olderId' => $olderId === null ? null : (int) $olderId,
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

    public function attachmentOpen(CaughtMail $caughtMail, int $index): StreamedResponse
    {
        $attachment = $caughtMail->attachment($index);
        $disk = CaughtMail::disk();
        abort_if($attachment === null || ! $disk->exists($caughtMail->attachmentPath($index)), 404);

        // Only allowlisted types; the stored (mail-controlled) type string is never echoed back
        $contentType = CaughtMail::previewContentType($attachment);
        abort_if($contentType === null, 404);

        $headers = ['Content-Type' => $contentType, 'X-Content-Type-Options' => 'nosniff'];

        // CSP sandbox blocks Chrome's PDF viewer, so PDFs rely on nosniff and the allowlisted type only
        if ($contentType !== 'application/pdf') {
            $headers['Content-Security-Policy'] = "sandbox; default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'";
        }

        $fileName = CaughtMail::sanitizeFileName($attachment['fileName']);

        return $disk->response($caughtMail->attachmentPath($index), $fileName !== '' ? $fileName : 'attachment-'.$index, $headers, 'inline');
    }

    private function paginatedMails(Request $request, array $filters): LengthAwarePaginator
    {
        $query = CaughtMail::query()
            // Bodies are not needed in the list
            ->select(['id', 'uuid', 'subject', 'from_addresses', 'to_addresses', 'cc_addresses', 'bcc_addresses', 'attachments', 'size', 'read_at', 'created_at'])
            ->filter($filters)
            ->orderByDesc('id');

        // Links must point to the list page also when rendered by the rows endpoint
        return $query->paginate(min(500, max(1, (int) config('mail-catcher.perPage'))))
            ->withPath(route('mail-catcher.index'))
            ->withQueryString();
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
