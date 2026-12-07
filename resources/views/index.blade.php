@extends('mail-catcher::layout')

@section('title', ($unreadCount > 0 ? '('.$unreadCount.') ' : '').__('mail-catcher::mail-catcher.title'))
@section('iconBadge', $unreadCount > 0 ? (string) $unreadCount : '')

@section('topbar')
    <span class="badge unread" id="unreadBadge" @if ($unreadCount === 0) hidden @endif>{{ __('mail-catcher::mail-catcher.unread') }}: <span id="unreadNumber">{{ $unreadCount }}</span></span>
    <span class="spacer"></span>
    <form class="search" method="GET" action="{{ route('mail-catcher.index') }}">
        <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('mail-catcher::mail-catcher.searchPlaceholder') }}" aria-label="{{ __('mail-catcher::mail-catcher.search') }}">
        <label class="check"><input type="checkbox" name="unread" value="1" @checked($filters['unread'])> {{ __('mail-catcher::mail-catcher.onlyUnread') }}</label>
        <label class="check"><input type="checkbox" name="body" value="1" @checked($filters['body'])> {{ __('mail-catcher::mail-catcher.searchInBody') }}</label>
        <button type="submit" class="button">{{ __('mail-catcher::mail-catcher.search') }}</button>
        @if ($hasFilters)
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
        @if ($filters['search'] !== '')
            <input type="hidden" name="search" value="{{ $filters['search'] }}">
        @endif
        @if ($filters['unread'])
            <input type="hidden" name="unread" value="1">
        @endif
        @if ($filters['body'])
            <input type="hidden" name="body" value="1">
        @endif
        <div class="card">
            <div class="toolbar">
                <input type="checkbox" id="selectAll" aria-label="{{ __('mail-catcher::mail-catcher.selectAll') }}" title="{{ __('mail-catcher::mail-catcher.selectAll') }}">
                <span class="count" id="selectedCount" data-template="{{ __('mail-catcher::mail-catcher.selectedCount') }}"></span>
                <button type="submit" class="button" formaction="{{ route('mail-catcher.markRead') }}" data-needs-selection disabled>{{ __('mail-catcher::mail-catcher.markRead') }}</button>
                <button type="submit" class="button" formaction="{{ route('mail-catcher.markUnread') }}" data-needs-selection disabled>{{ __('mail-catcher::mail-catcher.markUnread') }}</button>
                <button type="submit" class="button" formaction="{{ route('mail-catcher.download') }}" data-needs-selection disabled>{{ __('mail-catcher::mail-catcher.downloadZip') }}</button>
                <button type="submit" class="button danger" formaction="{{ route('mail-catcher.destroyMany') }}" data-needs-selection disabled data-confirm="{{ __('mail-catcher::mail-catcher.confirmDeleteSelected') }}">{{ __('mail-catcher::mail-catcher.delete') }}</button>
                <span class="spacer"></span>
                <button type="submit" class="button" name="all" value="1" formaction="{{ route('mail-catcher.markRead') }}">{{ $hasFilters ? __('mail-catcher::mail-catcher.markAllReadSearch') : __('mail-catcher::mail-catcher.markAllRead') }}</button>
                <button type="submit" class="button danger" name="all" value="1" formaction="{{ route('mail-catcher.destroyMany') }}" data-confirm="{{ $hasFilters ? __('mail-catcher::mail-catcher.confirmDeleteAllSearch', ['total' => ':total']) : __('mail-catcher::mail-catcher.confirmDeleteAll') }}">{{ $hasFilters ? __('mail-catcher::mail-catcher.deleteAllSearch') : __('mail-catcher::mail-catcher.deleteAll') }}</button>
            </div>
            <table
                id="mails"
                data-last-id="{{ $latestId }}"
                data-unread-count="{{ $unreadCount }}"
                data-total-count="{{ $totalCount }}"
                data-filtered-total="{{ $mails->total() }}"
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

    <div id="mailsPagination">
        @include('mail-catcher::partials.pagination')
    </div>
@endsection
