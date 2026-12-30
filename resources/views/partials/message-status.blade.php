@php
    $messageLabel = $statusLabel ?? $message->simple_status_label;
    $messageBadge = $statusBadge ?? $message->simple_status_badge_class;
    $messageReason = $message?->failure_reason;
@endphp
@if($messageReason)
<span class="badge {{ $messageBadge }}" data-tip="{{ $messageReason }}" tabindex="0" aria-label="{{ $messageLabel }}: {{ $messageReason }}">{{ $messageLabel }}<i class="fas fa-circle-info ml-1 text-[10px] opacity-60" aria-hidden="true"></i></span>
@else
<span class="badge {{ $messageBadge }}">{{ $messageLabel }}</span>
@endif
