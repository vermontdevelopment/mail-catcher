@if ($mails->hasPages())
    <nav class="pagination">
        <a class="button {{ $mails->onFirstPage() ? 'disabled' : '' }}" href="{{ $mails->previousPageUrl() }}">{{ __('mail-catcher::mail-catcher.previous') }}</a>
        <span class="muted">{{ __('mail-catcher::mail-catcher.page', ['current' => $mails->currentPage(), 'last' => $mails->lastPage()]) }}</span>
        <a class="button {{ $mails->hasMorePages() ? '' : 'disabled' }}" href="{{ $mails->nextPageUrl() }}">{{ __('mail-catcher::mail-catcher.next') }}</a>
    </nav>
@endif
