@extends('mail-catcher::layout')

@section('title', ($unreadCount > 0 ? '('.$unreadCount.') ' : '').__('mail-catcher::mail-catcher.title'))
@section('iconBadge', $unreadCount > 0 ? (string) $unreadCount : '')

@section('topbar')
    <span class="badge unread" id="unreadBadge" @if ($unreadCount === 0) hidden @endif>{{ __('mail-catcher::mail-catcher.unread') }}: <span id="unreadNumber">{{ $unreadCount }}</span></span>
    <span class="spacer"></span>
    <form class="search" method="GET" action="{{ route('mail-catcher.index') }}">
        <input type="search" name="search" value="{{ $search }}" placeholder="{{ __('mail-catcher::mail-catcher.searchPlaceholder') }}" aria-label="{{ __('mail-catcher::mail-catcher.search') }}">
        <button type="submit" class="button">{{ __('mail-catcher::mail-catcher.search') }}</button>
        @if ($search !== '')
            <a class="button" href="{{ route('mail-catcher.index') }}">{{ __('mail-catcher::mail-catcher.clearSearch') }}</a>
        @endif
    </form>
@endsection

@section('content')
    @if (session('mailCatcherSuccess'))
        <div class="flash success">{{ session('mailCatcherSuccess') }}</div>
    @endif
    @if (session('mailCatcherError') || $errors->any())
        <div class="flash error">{{ session('mailCatcherError') ?: $errors->first() }}</div>
    @endif

    <p class="notice">
        {{ __('mail-catcher::mail-catcher.notice') }}
        @if ($mails->onFirstPage())
            {{ __('mail-catcher::mail-catcher.autoRefresh') }}
        @endif
    </p>

    <form method="POST" action="{{ route('mail-catcher.markRead') }}" id="mailsForm">
        @csrf
        <input type="hidden" name="search" value="{{ $search }}">
        <div class="card">
            <div class="toolbar">
                <input type="checkbox" id="selectAll" aria-label="{{ __('mail-catcher::mail-catcher.selectAll') }}" title="{{ __('mail-catcher::mail-catcher.selectAll') }}">
                <span class="count" id="selectedCount" data-template="{{ __('mail-catcher::mail-catcher.selectedCount') }}"></span>
                <button type="submit" class="button" formaction="{{ route('mail-catcher.markRead') }}" data-needs-selection disabled>{{ __('mail-catcher::mail-catcher.markRead') }}</button>
                <button type="submit" class="button" formaction="{{ route('mail-catcher.markUnread') }}" data-needs-selection disabled>{{ __('mail-catcher::mail-catcher.markUnread') }}</button>
                <button type="submit" class="button" formaction="{{ route('mail-catcher.download') }}" data-needs-selection disabled>{{ __('mail-catcher::mail-catcher.downloadZip') }}</button>
                <button type="submit" class="button danger" formaction="{{ route('mail-catcher.destroyMany') }}" data-needs-selection disabled data-confirm="{{ __('mail-catcher::mail-catcher.confirmDeleteSelected') }}">{{ __('mail-catcher::mail-catcher.delete') }}</button>
                <span class="spacer"></span>
                <button type="submit" class="button" name="all" value="1" formaction="{{ route('mail-catcher.markRead') }}">{{ $search !== '' ? __('mail-catcher::mail-catcher.markAllReadSearch') : __('mail-catcher::mail-catcher.markAllRead') }}</button>
                <button type="submit" class="button danger" name="all" value="1" formaction="{{ route('mail-catcher.destroyMany') }}" data-confirm="{{ $search !== '' ? __('mail-catcher::mail-catcher.confirmDeleteAllSearch', ['search' => $search, 'total' => $mails->total()]) : __('mail-catcher::mail-catcher.confirmDeleteAll') }}">{{ $search !== '' ? __('mail-catcher::mail-catcher.deleteAllSearch') : __('mail-catcher::mail-catcher.deleteAll') }}</button>
            </div>
            <table
                id="mails"
                data-last-id="{{ $latestId }}"
                data-unread-count="{{ $unreadCount }}"
                data-total-count="{{ $totalCount }}"
                data-latest-id-url="{{ route('mail-catcher.latestId') }}"
                data-rows-url="{{ route('mail-catcher.rows') }}"
                data-polling-interval="{{ max(1, (int) config('mail-catcher.pollingIntervalSeconds')) }}"
                data-polling-enabled="{{ $mails->onFirstPage() ? '1' : '0' }}"
            >
                <tbody>
                    @include('mail-catcher::partials.rows')
                </tbody>
            </table>
        </div>
    </form>

    @if ($mails->hasPages())
        <nav class="pagination">
            <a class="button {{ $mails->onFirstPage() ? 'disabled' : '' }}" href="{{ $mails->previousPageUrl() }}">{{ __('mail-catcher::mail-catcher.previous') }}</a>
            <span class="muted">{{ __('mail-catcher::mail-catcher.page', ['current' => $mails->currentPage(), 'last' => $mails->lastPage()]) }}</span>
            <a class="button {{ $mails->hasMorePages() ? '' : 'disabled' }}" href="{{ $mails->nextPageUrl() }}">{{ __('mail-catcher::mail-catcher.next') }}</a>
        </nav>
    @endif
@endsection
