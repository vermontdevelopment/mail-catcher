@forelse ($mails as $mail)
    @php
        $recipients = collect([$mail->formattedTo(), $mail->formattedCc(), $mail->formattedBcc()])->filter()->implode(', ');
        $subject = $mail->subject ?: __('mail-catcher::mail-catcher.noSubject');
    @endphp
    <tr class="{{ $mail->isRead() ? '' : 'unread' }}" data-href="{{ route('mail-catcher.show', ['caughtMail' => $mail] + $listQuery) }}">
        <td class="check"><label><input type="checkbox" name="ids[]" value="{{ $mail->id }}"></label></td>
        <td class="sender" title="{{ $mail->formattedFrom() }}"><span class="dot"></span>{{ $mail->senderName() }}</td>
        <td class="subject">
            <a href="{{ route('mail-catcher.show', ['caughtMail' => $mail] + $listQuery) }}" style="color: inherit">{{ $subject }}</a>
            @if ($mail->attachmentCount() > 0)
                <span class="pill">{{ trans_choice('mail-catcher::mail-catcher.attachmentsPill', $mail->attachmentCount()) }}</span>
            @endif
        </td>
        <td class="recipients" title="{{ $recipients }}">{{ $recipients }}</td>
        <td class="size">{{ $mail->formattedSize() }}</td>
        <td class="time" title="{{ $mail->created_at->format('Y-m-d H:i:s') }}">{{ $mail->created_at->diffForHumans() }}</td>
    </tr>
@empty
    <tr>
        <td colspan="6" class="empty">
            <strong>{{ __('mail-catcher::mail-catcher.emptyTitle') }}</strong><br>
            {{ __('mail-catcher::mail-catcher.emptyHint') }}
        </td>
    </tr>
@endforelse
