@extends('mail-catcher::layout')

@section('title', ($mail->subject ?: __('mail-catcher::mail-catcher.noSubject')).' | '.__('mail-catcher::mail-catcher.title'))
@section('iconBadge', $unreadCount > 0 ? 'dot' : '')

@section('content')
    @php
        $activeTab = $mail->html_body !== null ? 'html' : 'text';
        $metaRows = [
            'from' => $mail->formattedFrom(),
            'to' => $mail->formattedTo(),
            'cc' => $mail->formattedCc(),
            'bcc' => $mail->formattedBcc(),
            'replyTo' => $mail->formattedReplyTo(),
        ];
    @endphp

    <div class="actions">
        <a class="button" href="{{ route('mail-catcher.index', $listQuery) }}">&larr; {{ __('mail-catcher::mail-catcher.backToList') }}</a>
        <a class="button {{ $newerId === null ? 'disabled' : '' }}" @if ($newerId !== null) href="{{ route('mail-catcher.show', ['caughtMail' => $newerId] + $listQuery) }}" @endif>&lsaquo; {{ __('mail-catcher::mail-catcher.newer') }}</a>
        <a class="button {{ $olderId === null ? 'disabled' : '' }}" @if ($olderId !== null) href="{{ route('mail-catcher.show', ['caughtMail' => $olderId] + $listQuery) }}" @endif>{{ __('mail-catcher::mail-catcher.older') }} &rsaquo;</a>
        <form method="POST" action="{{ route('mail-catcher.markOneUnread', $mail) }}">
            @csrf
            @foreach ($listQuery as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <button type="submit" class="button">{{ __('mail-catcher::mail-catcher.markUnread') }}</button>
        </form>
        <a class="button primary" href="{{ route('mail-catcher.eml', $mail) }}">{{ __('mail-catcher::mail-catcher.downloadEml') }}</a>
        <form method="POST" action="{{ route('mail-catcher.destroy', $mail) }}">
            @csrf
            @method('DELETE')
            @foreach ($listQuery as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <button type="submit" class="button danger" data-confirm="{{ __('mail-catcher::mail-catcher.confirmDeleteOne') }}">{{ __('mail-catcher::mail-catcher.delete') }}</button>
        </form>
        <span class="muted">{{ __('mail-catcher::mail-catcher.downloadEmlHint') }}</span>
    </div>

    <div class="card" style="margin-bottom: 16px">
        <div class="detailHeader">
            <h1>{{ $mail->subject ?: __('mail-catcher::mail-catcher.noSubject') }}</h1>
        </div>
        <dl class="meta">
            @foreach ($metaRows as $label => $value)
                @if ($value !== '')
                    <dt>{{ __('mail-catcher::mail-catcher.'.$label) }}</dt>
                    <dd>{{ $value }}</dd>
                @endif
            @endforeach
            <dt>{{ __('mail-catcher::mail-catcher.time') }}</dt>
            <dd>{{ $mail->created_at->format('Y-m-d H:i:s') }} <span class="muted">({{ $mail->created_at->diffForHumans() }})</span></dd>
            <dt>{{ __('mail-catcher::mail-catcher.size') }}</dt>
            <dd>{{ $mail->formattedSize() }}</dd>
            @if ($mail->message_id)
                <dt>{{ __('mail-catcher::mail-catcher.messageId') }}</dt>
                <dd>{{ $mail->message_id }}</dd>
            @endif
        </dl>
    </div>

    @if ($mail->attachmentCount() > 0)
        <div class="card attachments">
            <strong>{{ __('mail-catcher::mail-catcher.attachments') }} ({{ $mail->attachmentCount() }})</strong>
            <ul>
                @foreach ($mail->attachments as $attachment)
                    <li>
                        <a href="{{ route('mail-catcher.attachment', [$mail, $attachment['index']]) }}">{{ $attachment['fileName'] }}</a>
                        @if (\VermontDevelopment\MailCatcher\Models\CaughtMail::isPreviewable($attachment))
                            <a href="{{ route('mail-catcher.attachmentOpen', [$mail, $attachment['index']]) }}" target="_blank" rel="noopener">{{ __('mail-catcher::mail-catcher.open') }}</a>
                        @endif
                        <span class="pill">{{ \VermontDevelopment\MailCatcher\Models\CaughtMail::formatBytes($attachment['size']) }}</span>
                        @if ($attachment['isInline'])
                            <span class="pill">{{ __('mail-catcher::mail-catcher.inline') }}</span>
                        @endif
                        <span class="contentType" title="{{ $attachment['contentType'] }}">{{ $attachment['contentType'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="tabs">
        <button type="button" data-tab="html" class="{{ $activeTab === 'html' ? 'active' : '' }} {{ $mail->html_body === null ? 'empty' : '' }}" @if ($mail->html_body === null) title="{{ __('mail-catcher::mail-catcher.noHtmlBody') }}" @endif>{{ __('mail-catcher::mail-catcher.tabHtml') }}</button>
        <button type="button" data-tab="text" class="{{ $activeTab === 'text' ? 'active' : '' }} {{ $mail->text_body === null ? 'empty' : '' }}" @if ($mail->text_body === null) title="{{ __('mail-catcher::mail-catcher.noTextBodyHint') }}" @endif>{{ __('mail-catcher::mail-catcher.tabText') }}</button>
        <button type="button" data-tab="raw">{{ __('mail-catcher::mail-catcher.tabRaw') }}</button>
    </div>

    <div class="panel {{ $activeTab === 'html' ? 'active' : '' }}" data-panel="html">
        @if ($mail->html_body !== null)
            <div class="previewWidth">
                @foreach (['100%' => 'previewFull', '600px' => 'previewDesktop', '375px' => 'previewMobile'] as $width => $labelKey)
                    <button type="button" class="button" data-preview-width="{{ $width }}">{{ __('mail-catcher::mail-catcher.'.$labelKey) }}</button>
                @endforeach
            </div>
            {{-- Untrusted HTML: only via sandboxed iframe, never printed into this page --}}
            <div class="previewStage" id="previewStage">
                <iframe id="previewFrame" sandbox="allow-popups allow-popups-to-escape-sandbox" src="{{ route('mail-catcher.html', $mail) }}" title="{{ __('mail-catcher::mail-catcher.tabHtml') }}"></iframe>
            </div>
        @else
            <p class="muted">{{ __('mail-catcher::mail-catcher.noHtmlBody') }}</p>
        @endif
    </div>

    <div class="panel {{ $activeTab === 'text' ? 'active' : '' }}" data-panel="text">
        @if ($mail->text_body !== null)
            <pre>{{ $mail->text_body }}</pre>
        @else
            <p class="muted">{{ __('mail-catcher::mail-catcher.noTextBody') }}</p>
        @endif
    </div>

    <div class="panel" data-panel="raw">
        @if ($mail->isRawTruncated())
            <p class="muted">{{ __('mail-catcher::mail-catcher.rawTruncated') }}</p>
        @endif
        <pre data-raw-url="{{ route('mail-catcher.raw', $mail) }}" data-failed-text="{{ __('mail-catcher::mail-catcher.rawLoadFailed') }}">{{ __('mail-catcher::mail-catcher.loading') }}</pre>
    </div>
@endsection
