@extends('layouts.app')

@section('title', 'Invitations - ' . $event->name)

@section('content')
@php
    $canSendWhatsApp = auth()->user()->canSendOnEvent($event, \App\Models\Event::CHANNEL_WHATSAPP);
    $canSendSms = auth()->user()->canSendOnEvent($event, \App\Models\Event::CHANNEL_SMS);
    $accent = $event->card_accent_color ?: '#e11d48';
    $invitationTotal = max((int) $stats['total'], 1);
    $sentPct = (int) round(($stats['sent'] / $invitationTotal) * 100);
    $pendingPct = (int) round(($stats['pending'] / $invitationTotal) * 100);
    $failedPct = (int) round(($stats['failed'] / $invitationTotal) * 100);
@endphp

<!-- Breadcrumb -->
<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
    <a href="{{ route('events.show', $event) }}" class="text-sm font-medium text-surface-500 transition hover:text-surface-800">
        <i class="fas fa-arrow-left mr-1.5"></i> Back to {{ $event->name }}
    </a>
    <div class="flex items-center gap-2 text-xs text-surface-400">
        <span class="max-w-[160px] truncate">{{ $event->name }}</span>
        <i class="fas fa-chevron-right text-[8px]"></i>
        <span class="font-medium text-surface-600">Invitations</span>
    </div>
</div>

<!-- Header -->
<div class="card-surface mb-6 overflow-hidden border-l-4 border-primary-500">

    <div class="flex flex-col gap-5 p-5 sm:p-6 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0">
            <h1 class="font-display text-2xl font-bold leading-tight text-surface-900 sm:text-3xl">Invitations</h1>
            <div class="mt-2.5 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-sm text-surface-600">
                <span><i class="fas fa-calendar mr-1.5 text-surface-400"></i>{{ $event->event_date->format('d M Y') }}</span>
                <span><i class="fas fa-location-dot mr-1.5 text-surface-400"></i>{{ $event->location }}</span>
                <span><i class="fab fa-whatsapp mr-1.5 text-surface-400"></i>WhatsApp invitations</span>
            </div>
        </div>

        <div class="grid w-full shrink-0 grid-cols-2 gap-2 sm:flex sm:w-auto sm:flex-wrap sm:items-center">
            @if($canSendWhatsApp)
            <button type="button" id="sendAllPendingBtn" class="btn btn-primary">
                <i class="fab fa-whatsapp"></i> Send All Pending
            </button>
            @endif
            <a href="{{ route('events.invitations.export', array_merge(['event' => $event], request()->query())) }}"
                target="_blank" rel="noopener" class="btn btn-outline {{ $canSendWhatsApp ? '' : 'col-span-2' }} sm:col-span-1">
                <i class="fas fa-file-export"></i> Export QR List
            </a>
        </div>
    </div>

    @include('events.partials.section-nav', ['active' => 'invitations'])
</div>

<!-- Delivery summary -->
<div class="mb-6 grid grid-cols-2 gap-px overflow-hidden rounded-2xl border border-surface-200 bg-surface-200 shadow-soft lg:grid-cols-4">
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Total eligible</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900" id="stat-total">{{ $stats['total'] }}</p>
        <p class="mt-1 text-xs text-surface-400">Ready for delivery</p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Sent</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900" id="stat-sent">{{ $stats['sent'] }}</p>
        <p class="mt-1 text-xs text-surface-400">{{ $sentPct }}% delivered</p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Pending</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900" id="stat-pending">{{ $stats['pending'] }}</p>
        <p class="mt-1 text-xs text-surface-400">{{ $pendingPct }}% awaiting send</p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Failed</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight {{ $stats['failed'] > 0 ? 'text-red-600' : 'text-surface-900' }}" id="stat-failed">{{ $stats['failed'] }}</p>
        <p class="mt-1 text-xs text-surface-400">{{ $failedPct }}% need attention</p>
    </div>
</div>

<!-- Event Card Template & Stamping -->
<div class="card-surface mb-5 overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-100 px-4 py-3.5 sm:px-5">
        <div>
            <h2 class="text-sm font-semibold text-surface-900">Event Card Template &amp; Stamping</h2>
            <p class="mt-0.5 text-xs text-surface-500">Upload one card template — the system stamps each eligible guest's QR code, card type (SINGLE / DOUBLE), and guest ID automatically.</p>
        </div>
        <div class="flex items-center gap-1.5 text-xs">
            <span class="badge bg-amber-100 text-amber-800">
                Max {{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }} KB
            </span>
            <span class="badge {{ $event->hasCardTemplates() ? 'bg-green-100 text-green-700' : 'bg-surface-100 text-surface-500' }}">
                Template: {{ $event->hasCardTemplates() ? 'Ready' : 'Not set' }}
            </span>
        </div>
    </div>
    <form method="POST" action="{{ route('events.invitations.card-templates', $event) }}" enctype="multipart/form-data"
        class="p-4 sm:px-5 space-y-4" data-loading-text="Updating card template..." data-loading-hint="Stamping guest-specific cards for eligible guests."
        data-confirm="Save card template settings and propagate stamped cards to all eligible guests?"
        data-confirm-title="Save & Propagate Template"
        data-confirm-button="Save & Propagate"
        data-confirm-variant="primary">
        @csrf
        <input type="hidden" name="stamp_guest_name_present" value="1">
        <div class="rounded-xl border border-surface-200 bg-surface-50 p-3">
            <div class="flex items-start gap-3">
                @if($event->card_template_url)
                <a href="{{ $event->card_template_url }}" target="_blank" class="shrink-0">
                    <img src="{{ $event->card_template_url }}" alt="Event card template" class="h-16 w-12 rounded-lg border border-surface-200 bg-white object-cover shadow-xs">
                </a>
                @else
                <div class="flex h-16 w-12 shrink-0 items-center justify-center rounded-lg border border-dashed border-surface-300 bg-white text-surface-300">
                    <i class="fas fa-image"></i>
                </div>
                @endif
                <div class="min-w-0 flex-1">
                    <label for="eventCardTemplateImage" class="block text-xs font-semibold text-surface-800">Event Card Template (JPG, PNG, WEBP — Max {{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }} KB)</label>
                    <p class="mt-0.5 text-[11px] text-surface-400">Used for both Single and Double guests — the stamped QR block indicates SINGLE or DOUBLE automatically. File must not exceed {{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }} KB.</p>
                    <input type="file" name="card_template_image" id="eventCardTemplateImage" accept="image/jpeg,image/png,image/webp"
                        data-max-kb="{{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }}"
                        onchange="if (this.files[0] && this.files[0].size > {{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }} * 1024) { window.appAlert({ title: 'File Too Large', message: 'Card template must not exceed {{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }} KB. Selected file is ' + Math.ceil(this.files[0].size / 1024) + ' KB.', variant: 'warning' }); this.value = ''; }"
                        class="mt-2 block w-full text-xs text-surface-500 file:mr-2.5 file:rounded-lg file:border-0 file:bg-primary-50 file:px-2.5 file:py-1.5 file:text-xs file:font-medium file:text-primary-700 hover:file:bg-primary-100">
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
            <label class="flex cursor-pointer items-center gap-2.5 text-sm text-surface-700">
                <input type="checkbox" name="stamp_guest_name" value="1"
                    {{ $event->stamp_guest_name ? 'checked' : '' }}
                    class="h-4 w-4 rounded border-surface-300 text-primary-600 focus:ring-primary-500">
                <span>
                    <span class="font-medium text-surface-800">Stamp guest name on card</span>
                    <span class="hidden sm:inline text-xs text-surface-400"> — include each guest's name alongside the QR code &amp; guest ID</span>
                </span>
            </label>
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="fas fa-wand-magic-sparkles"></i> Save &amp; Propagate Cards
            </button>
        </div>
    </form>
</div>

<div class="card-surface mb-5 overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 px-4 pt-4 sm:px-5">
        <div>
            <h2 class="text-sm font-semibold text-surface-900">Find an invitation</h2>
            <p class="mt-0.5 text-xs text-surface-500">Filter by delivery status or RSVP reply</p>
        </div>
        @if(request()->hasAny(['search', 'send_status', 'rsvp']))
        <span class="badge bg-primary-50 text-primary-700">Filters active</span>
        @endif
    </div>
    <div class="p-4 sm:px-5">
        <form method="GET" action="{{ route('events.invitations.index', $event) }}" class="filter-bar"
            data-live-filter data-loading-text="Filtering invitations...">
            <div class="filter-search">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search by name, phone or ID..."
                    class="input-field !py-2" autocomplete="off">
            </div>
            <select name="send_status" class="input-field !py-2 !w-auto">
                <option value="">All WhatsApp Status</option>
                @foreach(['pending' => 'Pending', 'sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Read', 'failed' => 'Failed'] as $value => $label)
                <option value="{{ $value }}" {{ request('send_status') === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <select name="rsvp" class="input-field !py-2 !w-auto">
                <option value="">All RSVP</option>
                <option value="attending" {{ request('rsvp') === 'attending' ? 'selected' : '' }}>Nitahudhuria</option>
                <option value="not_attending" {{ request('rsvp') === 'not_attending' ? 'selected' : '' }}>Sitahudhuria</option>
                <option value="pending" {{ request('rsvp') === 'pending' ? 'selected' : '' }}>Pending</option>
            </select>
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="fas fa-magnifying-glass"></i> Filter
            </button>
            @if(request()->hasAny(['search', 'send_status', 'rsvp']))
            <a href="{{ route('events.invitations.index', $event) }}" class="text-surface-500 hover:text-surface-700 text-sm">Clear</a>
            @endif
        </form>
        <div class="mt-3 flex items-start gap-2 text-xs text-surface-500">
            <i class="fas fa-circle-info mt-0.5 text-surface-400"></i>
            <span>Guests appear here after paying at least <strong class="font-semibold text-surface-700">{{ number_format($event->single_card_minimum) }} TZS</strong>. Payments of <strong class="font-semibold text-surface-700">{{ number_format($event->double_card_minimum) }} TZS</strong> or more qualify for a Double card.</span>
        </div>
    </div>
</div>

@if($canSendWhatsApp)
<div id="bulkInvitationProgress" class="hidden card-surface p-4 mb-5 sm:px-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p id="bulkInvitationProgressText" class="text-sm font-medium text-surface-800">Preparing invitations...</p>
            <p class="text-xs text-surface-400 mt-0.5">Keep this page open while messages are sent one by one.</p>
        </div>
        <button type="button" id="stopBulkInvitationsBtn" class="text-sm font-medium text-red-600 hover:text-red-700">
            Stop after current
        </button>
    </div>
    <div class="mt-3 h-2 overflow-hidden rounded-full bg-surface-200">
        <div id="bulkInvitationProgressBar" class="h-full rounded-full bg-green-500 transition-all" style="width: 0%"></div>
    </div>
</div>
@endif

<div class="card-surface overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-surface-100 px-5 py-4 sm:px-6">
        <div>
            <h2 class="text-sm font-semibold text-surface-900">Invitation queue</h2>
            <p class="mt-0.5 text-xs text-surface-500">Send, retry and track every WhatsApp invitation</p>
        </div>
        <span class="badge bg-surface-100 text-surface-600">{{ number_format($invitations->total()) }} invitations</span>
    </div>
    @if($invitations->isEmpty())
    <div class="px-6 py-12 text-center">
        <p class="text-sm font-medium text-surface-700">No eligible invitations</p>
        <p class="mt-1 text-xs text-surface-500">Guests appear here once their paid amount meets the event's single-card minimum.</p>
    </div>
    @else
    <div class="overflow-x-auto responsive-table-wrap">
        <table class="w-full responsive-table">
            <thead>
                <tr class="border-b border-surface-100">
                    <th class="whitespace-nowrap py-2.5 pl-5 pr-4 text-left text-xs font-medium text-surface-500 sm:pl-6">Guest</th>
                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-xs font-medium text-surface-500">Phone</th>
                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-xs font-medium text-surface-500">Card</th>
                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-xs font-medium text-surface-500">WhatsApp</th>
                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-xs font-medium text-surface-500">SMS</th>
                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-xs font-medium text-surface-500">RSVP</th>
                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-xs font-medium text-surface-500">QR</th>
                    <th class="whitespace-nowrap px-4 py-2.5 text-left text-xs font-medium text-surface-500">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-surface-100">
                @foreach($invitations as $invitation)
                @php
                    $initials = collect(preg_split('/\s+/', trim($invitation->guest->full_name)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
                    $paidCardType = $event->cardTypeForAmount((float) $invitation->guest->paid_amount);
                    $cardType = $invitation->setRelation('event', $event)->cardType();
                    $cardTypeMode = $invitation->card_type_override ?? 'auto';
                    $whatsappStatus = $invitation->latestInvitationMessage?->simple_status_label ?? match ($invitation->send_status) {
                        'sent' => 'Sent',
                        'delivered' => 'Delivered',
                        'read' => 'Read',
                        'failed' => 'Failed',
                        default => 'Pending',
                    };
                    $whatsappStatusClass = match ($whatsappStatus) {
                        'Sent' => 'bg-green-100 text-green-700',
                        'Delivered' => 'bg-emerald-100 text-emerald-700',
                        'Read' => 'bg-teal-100 text-teal-700',
                        'Failed' => 'bg-red-100 text-red-700',
                        default => 'bg-amber-100 text-amber-700',
                    };
                @endphp
                <tr class="transition hover:bg-surface-50" id="row-{{ $invitation->id }}">
                    <td class="py-3 pl-5 pr-4 sm:pl-6" data-label="Guest">
                        <div class="flex items-center gap-3">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-surface-100 text-[11px] font-semibold text-surface-600">{{ $initials }}</div>
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-surface-900 lg:whitespace-nowrap">{{ $invitation->guest->full_name }}</div>
                                <div class="mt-0.5 font-mono text-[11px] text-surface-400">{{ $invitation->guest->unique_id }}</div>
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-sm" data-label="Phone">
                        @if($invitation->guest->phone_number)
                        <a href="tel:{{ $invitation->guest->phone_number }}" class="whitespace-nowrap text-surface-600 transition hover:text-primary-600">
                            {{ $invitation->guest->phone_number }}
                        </a>
                        @else
                        <span class="text-surface-300">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3" id="card-cell-{{ $invitation->id }}" data-label="Card">
                        <div class="flex items-center gap-2.5">
                            <div id="card-thumb-{{ $invitation->id }}" class="shrink-0">
                                @if($invitation->card_image_url)
                                <a href="{{ $invitation->card_image_url }}" target="_blank" title="View uploaded card" class="block shrink-0">
                                    <img src="{{ $invitation->card_image_url }}" alt="Invitation card" class="h-12 w-9 rounded-lg border border-surface-200 object-cover shadow-soft">
                                </a>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <label class="sr-only" for="card-type-{{ $invitation->id }}">Card type for {{ $invitation->guest->full_name }}</label>
                                <select id="card-type-{{ $invitation->id }}" class="card-type-select cursor-pointer rounded-full border-0 py-0.5 pl-2.5 pr-7 text-xs font-semibold focus:ring-2 focus:ring-brand-300 {{ $cardType === 'double' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700' }}"
                                    data-invitation-id="{{ $invitation->id }}"
                                    data-url="{{ route('events.invitations.card-type', [$event, $invitation]) }}"
                                    data-current="{{ $cardTypeMode }}"
                                    title="Change card type">
                                    <option value="auto" @selected($cardTypeMode === 'auto')>{{ ucfirst($paidCardType) }} (by payment)</option>
                                    <option value="single" @selected($cardTypeMode === 'single')>Single</option>
                                    <option value="double" @selected($cardTypeMode === 'double')>Double</option>
                                </select>
                                <div class="mt-1 whitespace-nowrap text-[11px] text-surface-400">Paid {{ number_format($invitation->guest->paid_amount) }} TZS</div>
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-3" id="status-cell-{{ $invitation->id }}" data-label="WhatsApp Message">
                        @include('partials.message-status', ['message' => $invitation->latestInvitationMessage, 'statusLabel' => $whatsappStatus, 'statusBadge' => $whatsappStatusClass])
                    </td>
                    <td class="px-4 py-3" id="sms-status-cell-{{ $invitation->id }}" data-label="SMS Message">
                        @if($invitation->latestSmsMessage)
                        @include('partials.message-status', ['message' => $invitation->latestSmsMessage])
                        @else
                        <span class="badge bg-amber-100 text-amber-700">Pending</span>
                        @endif
                    </td>
                    <td class="px-4 py-3" data-label="RSVP">
                        <span class="badge gap-1.5
                            {{ $invitation->rsvp_status === 'attending' ? 'bg-green-100 text-green-700' : '' }}
                            {{ $invitation->rsvp_status === 'not_attending' ? 'bg-red-100 text-red-700' : '' }}
                            {{ $invitation->rsvp_status === 'pending' ? 'bg-surface-100 text-surface-600' : '' }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $invitation->rsvp_status === 'attending' ? 'bg-green-500' : ($invitation->rsvp_status === 'not_attending' ? 'bg-red-500' : 'bg-surface-400') }}"></span>
                            {{ $invitation->rsvp_status === 'attending' ? 'Nitahudhuria' : ($invitation->rsvp_status === 'not_attending' ? 'Sitahudhuria' : 'Pending') }}
                        </span>
                    </td>
                    <td class="px-4 py-3" data-label="QR code">
                        <div class="inline-flex rounded-lg border border-surface-200 bg-white p-1">
                            <div class="qr-code-mini" data-value="{{ $invitation->qr_code_data }}"></div>
                        </div>
                    </td>
                    <td class="px-4 py-3 mobile-actions" id="action-cell-{{ $invitation->id }}" data-label="">
                        <div class="flex items-center gap-0.5">
                            <button type="button" class="upload-card-btn icon-action text-purple-600 hover:bg-purple-50 hover:text-purple-700"
                                data-invitation-id="{{ $invitation->id }}"
                                data-guest-name="{{ $invitation->guest->full_name }}"
                                data-upload-url="{{ route('events.invitations.upload-card', [$event, $invitation]) }}"
                                data-card-image-url="{{ $invitation->card_image_url }}"
                                data-card-type-mode="{{ $cardTypeMode }}"
                                data-paid-card-type="{{ $paidCardType }}"
                                data-stamp-guest-name="{{ $invitation->shouldStampGuestName() ? '1' : '0' }}"
                                title="{{ $invitation->card_image_path ? 'Change uploaded card image' : 'Upload card image' }}">
                                <i class="fas fa-cloud-arrow-up"></i>
                            </button>
                            <a href="{{ route('events.invitations.card', [$event, $invitation->guest]) }}" target="_blank" class="icon-action text-blue-600 hover:bg-blue-50 hover:text-blue-700" title="View card">
                                <i class="fas fa-id-card"></i>
                            </a>
                            <button type="button" class="copy-public-link-btn icon-action text-surface-500 hover:text-surface-700"
                                data-public-url="{{ route('invitation.public', $invitation->qr_code_data) }}"
                                title="Copy public invitation link">
                                <i class="fas fa-link"></i>
                            </button>
                            @if($canSendWhatsApp)
                            @php
                                $waMode = match ($invitation->send_status) { 'pending' => 'send', 'failed' => 'retry', default => 'resend' };
                            @endphp
                            <button type="button" class="prepare-invitation-btn icon-action font-medium {{ $waMode === 'retry' ? 'text-amber-600 hover:bg-amber-50 hover:text-amber-700' : 'text-green-600 hover:bg-green-50 hover:text-green-700' }}"
                                data-invitation-id="{{ $invitation->id }}"
                                data-guest-name="{{ $invitation->guest->full_name }}"
                                data-guest-unique-id="{{ $invitation->guest->unique_id }}"
                                data-phone="{{ $invitation->guest->phone_number }}"
                                data-mode="{{ $waMode }}"
                                data-action-url="{{ $waMode === 'send' ? route('events.invitations.send', [$event, $invitation]) : route('events.invitations.resend', [$event, $invitation]) }}"
                                data-resend-url="{{ route('events.invitations.resend', [$event, $invitation]) }}"
                                data-card-image-url="{{ $invitation->card_image_url }}"
                                data-stamp-guest-name="{{ $invitation->shouldStampGuestName() ? '1' : '0' }}"
                                data-public-url="{{ route('invitation.public', $invitation->qr_code_data) }}"
                                title="{{ ['send' => 'Send WhatsApp invitation', 'retry' => 'Retry WhatsApp invitation', 'resend' => 'Resend WhatsApp invitation'][$waMode] }}">
                                <span class="relative inline-flex"><i class="fab fa-whatsapp text-lg"></i>@if($waMode !== 'send')<i class="fas fa-rotate-right absolute -bottom-1 -right-2 rounded-full bg-white text-[9px]"></i>@endif</span>
                            </button>
                            @endif
                            @if($canSendSms)
                            <form method="POST" action="{{ route('events.invitations.send-sms', [$event, $invitation]) }}" class="inline-flex invitation-sms-form"
                                data-no-loading data-invitation-id="{{ $invitation->id }}" data-guest-name="{{ $invitation->guest->full_name }}"
                                data-resend="{{ $invitation->latestSmsMessage?->status === 'sent' || in_array($invitation->latestSmsMessage?->status, ['delivered', 'read'], true) ? 1 : 0 }}">
                                @csrf
                                <button type="submit" class="icon-action text-sky-600 hover:bg-sky-50 hover:text-sky-700"
                                    title="{{ $invitation->latestSmsMessage ? 'Resend invitation SMS' : 'Send invitation SMS' }}">
                                    <span class="relative inline-flex"><i class="fas fa-inbox"></i>@if($invitation->latestSmsMessage)<i class="fas fa-rotate-right absolute -bottom-1 -right-2 rounded-full bg-white text-[9px]"></i>@endif</span>
                                </button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="border-t border-surface-100 px-5 py-3.5 sm:px-6">
        {{ $invitations->links() }}
    </div>
    @endif
</div>

<!-- Dedicated Upload Card Modal -->
<div id="uploadCardModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="bg-white rounded-t-2xl sm:rounded-xl shadow-xl w-full max-w-md overflow-hidden" style="max-height: 92dvh;">
        <div class="px-6 py-4 border-b border-surface-100 flex items-center justify-between">
            <div>
                <h3 class="font-display font-bold text-lg text-surface-900">Upload Invitation Card</h3>
                <p class="text-xs text-surface-400 mt-0.5">Guest: <span id="uploadCardGuestName" class="font-semibold text-surface-800"></span></p>
            </div>
            <button type="button" onclick="closeUploadCardModal()" class="text-surface-400 hover:text-surface-600" title="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="uploadCardForm" method="POST" action="" enctype="multipart/form-data" data-no-loading>
            @csrf
            <div class="p-6 space-y-4 overflow-y-auto" style="max-height: calc(92vh - 145px);">
                <div id="uploadCardCurrentSection" class="hidden rounded-xl border border-surface-200 bg-surface-50 p-3 text-center">
                    <p class="text-xs font-medium uppercase tracking-wide text-surface-400 mb-2">Current Uploaded Card</p>
                    <img id="uploadCardCurrentImg" src="" alt="Current card" class="mx-auto max-h-48 rounded-lg border border-surface-200 object-contain shadow-sm">
                </div>

                <div>
                    <label for="uploadCardTypeInput" class="block text-sm font-medium text-surface-700 mb-1">Card Type</label>
                    <select name="card_type" id="uploadCardTypeInput" class="input-field">
                        <option value="auto" id="uploadCardTypeAuto">By payment</option>
                        <option value="single">Single (1 person)</option>
                        <option value="double">Double (2 people)</option>
                    </select>
                    <p class="text-[11px] text-surface-400 mt-1">Printed on the card next to the QR code.</p>
                </div>

                <div class="rounded-lg border border-surface-200 bg-surface-50 px-3 py-2.5">
                    <input type="hidden" name="stamp_guest_name" value="0">
                    <label class="flex cursor-pointer items-center gap-2.5 text-sm text-surface-700">
                        <input type="checkbox" name="stamp_guest_name" id="uploadCardStampNameInput" value="1"
                            class="h-4 w-4 rounded border-surface-300 text-primary-600 focus:ring-primary-500">
                        <span class="font-medium text-surface-800">Stamp guest name on card</span>
                    </label>
                </div>

                <div>
                    <label for="uploadCardFileInput" class="block text-sm font-medium text-surface-700 mb-1">
                        Select Card Image (JPG, PNG, WEBP)
                    </label>
                    <input type="file" name="card_image" id="uploadCardFileInput" accept="image/jpeg,image/png,image/webp" required
                        class="block w-full text-sm text-surface-500 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-brand-700 hover:file:bg-brand-100">
                    <p class="text-[11px] text-surface-400 mt-1">
                        Max size: {{ \App\Support\Uploads::MAX_CARD_IMAGE_MB }} MB. If a card is already uploaded, uploading a new one will override it.
                    </p>
                </div>

                <div id="uploadCardNewPreviewSection" class="hidden rounded-xl border border-brand-200 bg-brand-50/40 p-3 text-center">
                    <p class="text-xs font-semibold text-brand-700 mb-2">New Card Preview</p>
                    <img id="uploadCardNewPreviewImg" src="" alt="New card preview" class="mx-auto max-h-48 rounded-lg border border-brand-200 object-contain shadow-sm">
                </div>

                <div id="uploadCardProgress" class="hidden rounded-lg bg-surface-50 p-3">
                    <div class="flex items-center gap-2 text-xs text-surface-500">
                        <i class="fas fa-spinner fa-spin text-brand-600"></i>
                        <span>Uploading card image...</span>
                    </div>
                </div>
            </div>
            <div class="px-6 py-4 bg-surface-50 border-t border-surface-100 flex justify-end gap-3">
                <button type="button" onclick="closeUploadCardModal()" class="btn btn-outline">Cancel</button>
                <button type="submit" id="uploadCardSubmitBtn" class="btn btn-primary">
                    <i class="fas fa-cloud-arrow-up mr-2"></i> Upload Card
                </button>
            </div>
        </form>
    </div>
</div>

@if($canSendWhatsApp)
<div id="invitationModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="bg-white rounded-t-2xl sm:rounded-xl shadow-xl w-full max-w-xl overflow-hidden" style="max-height: 92dvh;">
        <div class="px-6 py-4 border-b border-surface-100 flex items-center justify-between">
            <div>
                <h3 class="font-display font-bold text-lg text-surface-900">Prepare Invitation</h3>
                <p class="text-xs text-surface-400 mt-0.5">Upload or review the guest card, review the message, then send.</p>
            </div>
            <button type="button" onclick="closeInvitationModal()" class="text-surface-400 hover:text-surface-600" title="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="invitationForm" method="POST" action="" enctype="multipart/form-data" data-no-loading>
            @csrf
            <div class="p-6 space-y-5 overflow-y-auto" style="max-height: calc(92vh - 145px);">
                <div class="rounded-lg bg-surface-50 p-3">
                    <p class="text-sm text-surface-600">
                        Sending invitation to <span id="invitationGuestName" class="font-bold text-surface-900"></span>
                    </p>
                    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-surface-400">
                        <span id="invitationGuestPhone"></span>
                        <span id="invitationGuestId"></span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label for="invitationTemplateInput" class="block text-sm font-medium text-surface-700">
                                WhatsApp template
                            </label>
                            @if(Auth::user()->isAdmin())
                            <a href="{{ route('admin.whatsapp-templates.index') }}" target="_blank" class="text-xs text-primary-600 hover:text-primary-700 inline-flex items-center gap-1">
                                <i class="fas fa-rotate text-[10px]"></i> Sync Templates
                            </a>
                            @endif
                        </div>
                        @if(!empty($whatsappTemplates) && $whatsappTemplates->isNotEmpty())
                        <select name="template_name" id="invitationTemplateInput" class="input-field">
                            @foreach($whatsappTemplates as $tmpl)
                            <option value="{{ $tmpl->name }}" data-language="{{ $tmpl->language }}" {{ ($defaultInvitationTemplate?->id === $tmpl->id) ? 'selected' : '' }}>
                                {{ $tmpl->name }} ({{ $tmpl->language }}) @if($tmpl->status !== 'APPROVED') [{{ $tmpl->status }}] @endif
                            </option>
                            @endforeach
                        </select>
                        <input type="hidden" name="template_language" id="invitationTemplateLanguage" value="{{ $defaultInvitationTemplate?->language ?? $whatsappTemplates->first()?->language ?? config('services.whatsapp.template_language') }}">
                        @else
                        <input type="text" name="template_name" id="invitationTemplateInput"
                            list="invitationTemplateOptions"
                            value="{{ config('services.whatsapp.template_name') }}"
                            class="input-field" placeholder="e.g. wedding_invitation">
                        <datalist id="invitationTemplateOptions">
                            @foreach(config('services.whatsapp.invitation_templates', []) as $template)
                            <option value="{{ $template }}"></option>
                            @endforeach
                        </datalist>
                        <input type="hidden" name="template_language" id="invitationTemplateLanguage" value="{{ config('services.whatsapp.template_language') }}">
                        @endif
                        <p class="text-[10px] text-surface-400 mt-1">
                            Your approved template needs 5 body parameters: guest name, event name, event date, hall &amp; location, and time, plus a URL button using the guest invitation code.
                        </p>
                    </div>
                    <div>
                        <label for="invitationPublicUrl" class="block text-sm font-medium text-surface-700 mb-1">
                            Public invitation link
                        </label>
                        <div class="flex gap-2">
                            <input type="text" id="invitationPublicUrl" readonly class="input-field text-[11px]">
                            <button type="button" onclick="copyInvitationLink()" class="btn btn-outline shrink-0" title="Copy link">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                        <p class="text-[10px] text-surface-400 mt-1">
                            Share this link by SMS too. It opens the guest invitation and card download.
                        </p>
                    </div>
                </div>

                <div id="invitationCardSection" class="space-y-3">
                    <!-- Notice when no card is uploaded yet -->
                    <div id="invitationCardNotUploadedNotice" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 flex items-start gap-2">
                        <i class="fas fa-circle-exclamation mt-0.5 text-amber-600 shrink-0"></i>
                        <div>
                            <p class="font-semibold">No invitation card uploaded yet for this guest.</p>
                            <p class="mt-0.5 text-amber-700">Please upload the card image below for this guest so they receive their personalized card.</p>
                        </div>
                    </div>

                    <!-- Notice when card is already uploaded -->
                    <div id="invitationCardAlreadyUploadedNotice" class="hidden rounded-xl border border-green-200 bg-green-50 p-3 text-xs text-green-800 flex items-start gap-2">
                        <i class="fas fa-circle-check mt-0.5 text-green-600 shrink-0"></i>
                        <div>
                            <p class="font-semibold">Invitation card is already uploaded.</p>
                            <p class="mt-0.5 text-green-700">The current card is displayed below. Uploading a new image will override it.</p>
                        </div>
                    </div>

                    <div>
                        <label for="invitationCardInput" id="invitationCardInputLabel" class="block text-sm font-medium text-surface-700 mb-1">
                            Invitation card image
                        </label>
                        <input type="file" name="card_image" id="invitationCardInput" accept="image/jpeg,image/png,image/webp"
                            class="block w-full text-sm text-surface-500 file:mr-3 file:rounded-lg file:border-0 file:bg-green-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-green-700 hover:file:bg-green-100">
                        <p class="text-[11px] text-surface-400 mt-1" id="invitationCardInputHelp">
                            JPG, PNG or WEBP up to {{ \App\Support\Uploads::MAX_CARD_IMAGE_MB }} MB.
                        </p>
                    </div>

                    <div class="rounded-lg border border-surface-200 bg-surface-50 px-3 py-2.5">
                        <input type="hidden" name="stamp_guest_name" value="0">
                        <label class="flex cursor-pointer items-center gap-2.5 text-sm text-surface-700">
                            <input type="checkbox" name="stamp_guest_name" id="invitationStampNameInput" value="1"
                                class="h-4 w-4 rounded border-surface-300 text-primary-600 focus:ring-primary-500">
                            <span class="font-medium text-surface-800">Stamp guest name on card</span>
                        </label>
                    </div>

                    <div class="rounded-xl border border-surface-200 bg-surface-50 p-3">
                        <div class="flex items-center justify-between gap-3">
                            <span id="invitationCardPreviewLabel" class="text-xs font-medium uppercase tracking-wide text-surface-400">Card preview</span>
                            <a id="invitationCurrentCardLink" href="#" target="_blank" class="hidden text-xs text-blue-600 hover:text-blue-700">
                                Open current image <i class="fas fa-external-link-alt ml-1"></i>
                            </a>
                        </div>
                        <div id="invitationCardPreviewWrap" class="hidden mt-3">
                            <img id="invitationCardPreview" src="" alt="Invitation card preview"
                                class="mx-auto max-h-56 rounded-lg border border-surface-200 bg-white object-contain shadow-sm">
                        </div>
                        <div id="invitationCardEmpty" class="mt-3 rounded-lg border border-dashed border-surface-300 bg-white px-4 py-8 text-center text-xs text-surface-400">
                            No guest card uploaded yet. Select an image above to upload and preview.
                        </div>
                    </div>
                </div>

                <div>
                    <div class="flex items-center justify-between gap-3 mb-2">
                        <span class="text-sm font-medium text-surface-700">WhatsApp message preview</span>
                        <span id="invitationTemplateName" class="text-[10px] text-surface-400"></span>
                    </div>
                    <div class="rounded-xl p-3" style="background-color: #e5ddd5;">
                        <div class="ml-auto max-w-[96%] rounded-lg p-2 shadow-sm" style="background-color: #dcf8c6;">
                            <img id="invitationMessageImage" src="" alt="" class="hidden mb-2 max-h-64 w-full rounded object-cover">
                            <p id="invitationMessageText" class="whitespace-pre-line text-sm text-surface-800"></p>
                            <div id="invitationMessageButtonWrap" class="mt-2 hidden border-t border-black/10 pt-2">
                                <a id="invitationMessageButton" href="#" target="_blank" rel="noopener"
                                    class="flex w-full items-center justify-center gap-1.5 rounded-md bg-white/80 px-3 py-2 text-center text-xs font-semibold text-[#00a884] shadow-xs hover:bg-white">
                                    <i class="fas fa-arrow-up-right-from-square text-[10px]"></i>
                                    <span id="invitationMessageButtonLabel">Open invitation</span>
                                </a>
                            </div>
                            <div class="mt-1 text-right text-[10px] text-slate-500">WhatsApp preview</div>
                        </div>
                    </div>
                    <p class="text-[10px] text-surface-400 mt-1">
                        The wording is controlled by your approved Meta template. This preview shows the guest details and header image that will be sent.
                    </p>
                </div>

                <div id="invitationSendProgress" class="hidden rounded-lg bg-surface-50 p-3">
                    <div class="flex items-center gap-2 text-xs text-surface-500">
                        <i class="fas fa-spinner fa-spin text-green-600"></i>
                        <span id="invitationSendProgressText">Uploading card and sending invitation...</span>
                    </div>
                </div>
            </div>
            <div class="px-6 py-4 bg-surface-50 border-t border-surface-100 flex justify-end gap-3">
                <button type="button" onclick="closeInvitationModal()" class="btn btn-outline">Cancel</button>
                <button type="submit" id="invitationSubmitBtn" class="btn btn-success">
                    <i class="fab fa-whatsapp mr-2"></i> Send Invitation
                </button>
            </div>
        </form>
    </div>
</div>
@endif

<div id="invitationToast" class="hidden fixed bottom-24 right-4 z-[80] max-w-sm rounded-xl px-5 py-3 text-sm font-medium text-white shadow-2xl md:bottom-5 md:right-5"></div>
@endsection

@push('scripts')
<script>
loadScriptWithFallback([
    'https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js',
    'https://unpkg.com/qrcodejs@1.0.0/qrcode.min.js',
    'https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js'
], function () {
    document.querySelectorAll('.qr-code-mini').forEach(el => {
        new QRCode(el, {
            text: el.dataset.value,
            width: 40,
            height: 40,
            colorDark: '#1a1a1a',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
        });
    });
});

const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const invitationPreviewData = {
    eventName: {!! json_encode($event->name) !!},
    eventDate: {!! json_encode($event->event_date->format('d-M-Y')) !!},
    eventTime: {!! json_encode($event->event_time) !!},
    location: {!! json_encode($event->location) !!},
    hall: {!! json_encode($event->hall) !!},
    eventVenue: {!! json_encode(trim(implode(' ', array_filter([$event->hall, $event->location])))) !!},
    coverImageUrl: {!! json_encode($event->cover_image_url ?: config('services.whatsapp.default_image_url')) !!},
    templateName: {!! json_encode($defaultInvitationTemplate?->name ?? config('services.whatsapp.template_name')) !!},
    pendingUrl: {!! json_encode(route('events.invitations.pending', $event)) !!},
    publicUrl: null,
};

const invitationTemplates = {!! json_encode($whatsappTemplates->mapWithKeys(function ($template) {
    return [$template->name.'|'.$template->language => [
        'name' => $template->name,
        'language' => $template->language,
        'body_text' => $template->body_text,
        'components' => $template->components ?? [],
    ]];
})) !!};

let activeInvitation = null;
let invitationPreviewObjectUrl = null;
let sendingInvitation = false;
let sendingAllInvitations = false;
let stopBulkInvitations = false;
let invitationToastTimer = null;

let activeUploadInvitation = null;
let uploadPreviewObjectUrl = null;
let uploadingCard = false;

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, function (char) {
        return {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[char];
    });
}

function showInvitationToast(message, type) {
    const toast = document.getElementById('invitationToast');
    clearTimeout(invitationToastTimer);
    toast.className = 'fixed bottom-5 right-5 z-[80] max-w-sm rounded-xl px-5 py-3 text-sm font-medium text-white shadow-2xl ' +
        (type === 'warning' ? 'bg-amber-600' : 'bg-green-600');
    toast.textContent = message;
    toast.classList.remove('hidden');
    invitationToastTimer = setTimeout(() => toast.classList.add('hidden'), 10000);
}

function updateStatCounters(stats) {
    if (!stats) return;
    const map = { total: 'stat-total', sent: 'stat-sent', pending: 'stat-pending', failed: 'stat-failed' };
    Object.entries(map).forEach(([key, id]) => {
        const el = document.getElementById(id);
        if (el && typeof stats[key] !== 'undefined') el.textContent = stats[key];
    });
}

function updateInvitationThumbnail(invitationId, url) {
    const container = document.getElementById('card-thumb-' + invitationId);
    if (container) {
        if (url) {
            container.innerHTML = `
                <a href="${escapeHtml(url)}" target="_blank" title="View uploaded card" class="block shrink-0">
                    <img src="${escapeHtml(url)}" alt="Invitation card" class="h-14 w-10 rounded border border-surface-200 object-cover shadow-xs hover:opacity-90">
                </a>
            `;
        } else {
            container.innerHTML = '';
        }
    }

    // Update upload button and prepare/send button data attributes across the row
    const uploadButtons = document.querySelectorAll(`.upload-card-btn[data-invitation-id="${invitationId}"]`);
    uploadButtons.forEach(btn => {
        btn.dataset.cardImageUrl = url || '';
        btn.setAttribute('title', url ? 'Change uploaded card image' : 'Upload card image');
    });

    const prepareBtn = document.querySelector(`.prepare-invitation-btn[data-invitation-id="${invitationId}"]`);
    if (prepareBtn) {
        prepareBtn.dataset.cardImageUrl = url || '';
    }

    if (activeInvitation && String(activeInvitation.id) === String(invitationId)) {
        activeInvitation.cardImageUrl = url || null;
        const currentLink = document.getElementById('invitationCurrentCardLink');
        const notUploadedNotice = document.getElementById('invitationCardNotUploadedNotice');
        const alreadyUploadedNotice = document.getElementById('invitationCardAlreadyUploadedNotice');
        const cardInputLabel = document.getElementById('invitationCardInputLabel');
        const cardInputHelp = document.getElementById('invitationCardInputHelp');

        if (url) {
            if (currentLink) {
                currentLink.href = url;
                currentLink.classList.remove('hidden');
            }
            if (alreadyUploadedNotice) alreadyUploadedNotice.classList.remove('hidden');
            if (notUploadedNotice) notUploadedNotice.classList.add('hidden');
            if (cardInputLabel) cardInputLabel.textContent = 'Replace / Override Card Image (optional)';
            if (cardInputHelp) cardInputHelp.textContent = 'JPG, PNG or WEBP up to {{ \App\Support\Uploads::MAX_CARD_IMAGE_MB }} MB. Uploading a new image will override the current card for this guest.';
            setInvitationImage(url, 'Uploaded guest card (Ready to send)');
        } else {
            if (currentLink) currentLink.classList.add('hidden');
            if (alreadyUploadedNotice) alreadyUploadedNotice.classList.add('hidden');
            if (notUploadedNotice) notUploadedNotice.classList.remove('hidden');
            if (cardInputLabel) cardInputLabel.textContent = 'Upload Invitation Card Image';
            if (cardInputHelp) cardInputHelp.textContent = 'JPG, PNG or WEBP up to {{ \App\Support\Uploads::MAX_CARD_IMAGE_MB }} MB. Please upload a card image for this guest.';
            setInvitationImage(invitationPreviewData.coverImageUrl, 'Event cover fallback (No guest card uploaded)');
        }
    }
}

function capitalize(value) {
    value = String(value || '');
    return value.charAt(0).toUpperCase() + value.slice(1);
}

function updateCardTypeSelect(invitationId, invitation) {
    if (!invitation?.card_type) return;

    const select = document.querySelector(`.card-type-select[data-invitation-id="${invitationId}"]`);
    if (select) {
        select.value = invitation.card_type_mode;
        select.dataset.current = invitation.card_type_mode;
        const isDouble = invitation.card_type === 'double';
        select.classList.toggle('bg-purple-100', isDouble);
        select.classList.toggle('text-purple-700', isDouble);
        select.classList.toggle('bg-blue-100', !isDouble);
        select.classList.toggle('text-blue-700', !isDouble);
    }

    document.querySelectorAll(`.upload-card-btn[data-invitation-id="${invitationId}"]`).forEach(btn => {
        btn.dataset.cardTypeMode = invitation.card_type_mode;
        if (typeof invitation.stamp_guest_name === 'boolean') {
            btn.dataset.stampGuestName = invitation.stamp_guest_name ? '1' : '0';
        }
    });
    if (typeof invitation.stamp_guest_name === 'boolean') {
        document.querySelectorAll(`.prepare-invitation-btn[data-invitation-id="${invitationId}"]`).forEach(btn => {
            btn.dataset.stampGuestName = invitation.stamp_guest_name ? '1' : '0';
        });
    }
}

document.querySelector('tbody')?.addEventListener('change', async function (event) {
    const select = event.target.closest('.card-type-select');
    if (!select) return;

    const chosenLabel = select.options[select.selectedIndex]?.text || select.value;
    const confirmed = await window.appConfirm({
        title: 'Update Card Type',
        message: 'Update card type to "' + chosenLabel + '" and re-stamp this guest\'s card?',
        confirmText: 'Update & Re-stamp',
        variant: 'primary',
    });
    if (!confirmed) {
        select.value = select.dataset.current;
        return;
    }

    const invitationId = select.dataset.invitationId;
    const body = new FormData();
    body.append('card_type', select.value);
    select.disabled = true;

    try {
        const response = await fetch(select.dataset.url, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body,
        });
        const data = await response.json();

        if (response.ok && data.success) {
            updateCardTypeSelect(invitationId, data.invitation);
            updateInvitationThumbnail(invitationId, data.invitation.card_image_url || '');
            showInvitationToast(data.message, 'success');
            return;
        }

        select.value = select.dataset.current;
        showInvitationToast(data.message || 'Could not change the card type.', 'warning');
    } catch (err) {
        select.value = select.dataset.current;
        showInvitationToast('Network error while changing the card type.', 'warning');
    } finally {
        select.disabled = false;
    }
});

function invitationStatusBadge(status, reason) {
    const label = ({
        sent: 'Sent',
        accepted: 'Sent',
        delivered: 'Delivered',
        read: 'Read',
        failed: 'Failed',
    })[status] || 'Pending';
    const badgeClass = ({
        Sent: 'bg-green-100 text-green-700',
        Delivered: 'bg-emerald-100 text-emerald-700',
        Read: 'bg-teal-100 text-teal-700',
        Failed: 'bg-red-100 text-red-700',
        Pending: 'bg-amber-100 text-amber-700',
    })[label];

    return window.statusBadgeHtml(label, badgeClass, reason);
}

function updateInvitationRow(invitationId, data) {
    const statusCell = document.getElementById('status-cell-' + invitationId);
    const actionCell = document.getElementById('action-cell-' + invitationId);
    if (!statusCell || !actionCell) return;

    const sendStatus = data.invitation?.send_status || (data.success ? 'sent' : 'pending');
    statusCell.innerHTML = invitationStatusBadge(sendStatus, sendStatus === 'failed' ? data.invitation?.whatsapp_status?.failure_reason : null);

    const whatsappButton = actionCell.querySelector('.prepare-invitation-btn');
    if (whatsappButton && (data.success || sendStatus === 'failed')) {
        const mode = data.success ? 'resend' : 'retry';
        whatsappButton.dataset.mode = mode;
        whatsappButton.dataset.actionUrl = whatsappButton.dataset.resendUrl;
        whatsappButton.title = mode === 'resend' ? 'Resend WhatsApp invitation' : 'Retry WhatsApp invitation';
        whatsappButton.classList.toggle('text-green-600', mode === 'resend');
        whatsappButton.classList.toggle('text-amber-600', mode === 'retry');
        whatsappButton.innerHTML = '<span class="relative inline-flex"><i class="fab fa-whatsapp text-lg"></i><i class="fas fa-rotate-right absolute -bottom-1 -right-2 rounded-full bg-white text-[9px]"></i></span>';
    }

    if (data.invitation?.card_image_url) {
        updateInvitationThumbnail(invitationId, data.invitation.card_image_url);
    }

    if (typeof data.invitation?.stamp_guest_name === 'boolean') {
        const flag = data.invitation.stamp_guest_name ? '1' : '0';
        actionCell.querySelectorAll('.upload-card-btn, .prepare-invitation-btn').forEach(btn => {
            btn.dataset.stampGuestName = flag;
        });
    }
}

function invitationTemplateRecord() {
    const input = document.getElementById('invitationTemplateInput');
    if (!input) return null;

    const name = (input.value || invitationPreviewData.templateName || '').trim();
    const language = document.getElementById('invitationTemplateLanguage')?.value || '';
    const key = name + '|' + language;

    if (invitationTemplates[key]) return invitationTemplates[key];

    return Object.values(invitationTemplates).find(template => template.name === name) || null;
}

function invitationBodyParameterCount(text) {
    const matches = String(text || '').match(/\{\{\s*(\d+)\s*\}\}/g) || [];
    const indexes = matches.map(match => Number(match.replace(/\D/g, ''))).filter(Number.isFinite);

    return indexes.length ? Math.max(...indexes) : 0;
}

function invitationParameterKeys(text) {
    const count = invitationBodyParameterCount(text);

    if (count === 1) return ['name'];
    if (count === 2) return ['name', 'code'];
    if (count === 3) return ['name', 'event', 'date'];
    if (count === 4) return ['name', 'code', 'date', 'link'];

    return ['name', 'event', 'date', 'venue', 'time', 'code', 'link'].slice(0, count || 5);
}

function invitationMessageValues(template, guestName) {
    const values = {
        name: guestName,
        event: invitationPreviewData.eventName,
        date: invitationPreviewData.eventDate,
        venue: invitationPreviewData.eventVenue,
        time: invitationPreviewData.eventTime || '',
        code: activeInvitation?.guestUniqueId || '',
        link: activeInvitation?.publicUrl || '',
    };

    return invitationParameterKeys(template?.body_text).map(key => values[key] ?? '');
}

function fillTemplatePlaceholders(text, values) {
    return String(text || '').replace(/\{\{\s*(\d+)\s*\}\}/g, function (match, index) {
        const value = values[Number(index) - 1];
        return value !== undefined && value !== null ? String(value) : match;
    });
}

function invitationFallbackText(values) {
    const lines = [
        values[0] + ',',
        'Unakaribishwa kwenye ' + values[1] + '.',
        'Tarehe: ' + values[2],
        'Mahali: ' + values[3],
    ];

    if (values[4]) {
        lines.push('Muda: ' + values[4]);
    }

    return lines.join('\n');
}

function invitationUrlButton(template) {
    const buttonsComponent = (template?.components || []).find(component =>
        String(component.type || '').toUpperCase() === 'BUTTONS'
    );
    const buttons = buttonsComponent?.buttons || [];

    return buttons.find(button => String(button.type || '').toUpperCase() === 'QUICK_REPLY'
            && String(button.text || '').trim().toLowerCase() === 'view')
        || null;
}

function updateInvitationMessagePreview() {
    if (!activeInvitation) return;

    const template = invitationTemplateRecord();
    const values = invitationMessageValues(template, activeInvitation.guestName);
    const text = template?.body_text
        ? fillTemplatePlaceholders(template.body_text, values)
        : invitationFallbackText(values);

    document.getElementById('invitationMessageText').textContent = text;

    const button = invitationUrlButton(template);
    const buttonWrap = document.getElementById('invitationMessageButtonWrap');
    const buttonLink = document.getElementById('invitationMessageButton');
    const buttonLabel = document.getElementById('invitationMessageButtonLabel');
    const fallbackUrl = activeInvitation.publicUrl || '#';

    if (button || activeInvitation.publicUrl) {
        buttonLabel.textContent = button?.text || 'Open invitation';
        buttonLink.href = activeInvitation.publicUrl
            || (button?.url ? button.url.replace(/\{\{\s*1\s*\}\}/g, encodeURIComponent(activeInvitation.guestUniqueId)) : fallbackUrl);
        buttonWrap.classList.remove('hidden');
    } else {
        buttonWrap.classList.add('hidden');
        buttonLink.href = '#';
    }
}

function setInvitationImage(url, label) {
    const imageWrap = document.getElementById('invitationCardPreviewWrap');
    const cardImage = document.getElementById('invitationCardPreview');
    const emptyState = document.getElementById('invitationCardEmpty');
    const messageImage = document.getElementById('invitationMessageImage');

    const previewLabelEl = document.getElementById('invitationCardPreviewLabel');
    if (previewLabelEl) previewLabelEl.textContent = label;

    if (url) {
        cardImage.src = url;
        messageImage.src = url;
        imageWrap.classList.remove('hidden');
        emptyState.classList.add('hidden');
        messageImage.classList.remove('hidden');
    } else {
        cardImage.removeAttribute('src');
        messageImage.removeAttribute('src');
        imageWrap.classList.add('hidden');
        emptyState.classList.remove('hidden');
        messageImage.classList.add('hidden');
    }
}

function resetInvitationModalState() {
    if (invitationPreviewObjectUrl) {
        URL.revokeObjectURL(invitationPreviewObjectUrl);
        invitationPreviewObjectUrl = null;
    }

    const cardInput = document.getElementById('invitationCardInput');
    if (cardInput) cardInput.value = '';
    document.getElementById('invitationSendProgress').classList.add('hidden');

    const submitButton = document.getElementById('invitationSubmitBtn');
    submitButton.disabled = false;
    submitButton.classList.remove('opacity-70', 'cursor-not-allowed');
    submitButton.innerHTML = '<i class="fab fa-whatsapp mr-2"></i> ' + (activeInvitation?.mode === 'resend' ? 'Resend Invitation' : 'Send Invitation');
}

function openInvitationModal(button) {
    const cardImageUrl = (button.dataset.cardImageUrl && button.dataset.cardImageUrl.trim() !== '')
        ? button.dataset.cardImageUrl.trim()
        : null;

    activeInvitation = {
        id: button.dataset.invitationId,
        guestName: button.dataset.guestName,
        guestUniqueId: button.dataset.guestUniqueId,
        phone: button.dataset.phone,
        actionUrl: button.dataset.actionUrl,
        mode: button.dataset.mode || 'send',
        cardImageUrl: cardImageUrl,
        publicUrl: button.dataset.publicUrl || '',
    };

    invitationPreviewData.publicUrl = activeInvitation.publicUrl;

    document.getElementById('invitationForm').action = activeInvitation.actionUrl;
    const templateInput = document.getElementById('invitationTemplateInput');
    const templateLangInput = document.getElementById('invitationTemplateLanguage');
    if (templateInput) {
        if (templateInput.tagName === 'SELECT') {
            const selectedOpt = templateInput.options[templateInput.selectedIndex];
            if (templateLangInput && selectedOpt) {
                templateLangInput.value = selectedOpt.dataset.language || '';
            }
            const langLabel = selectedOpt && selectedOpt.dataset.language ? ' (' + selectedOpt.dataset.language + ')' : '';
            document.getElementById('invitationTemplateName').textContent = 'Template: ' + (templateInput.value || '') + langLabel;
        } else {
            templateInput.value = invitationPreviewData.templateName;
            document.getElementById('invitationTemplateName').textContent = 'Template: ' + invitationPreviewData.templateName;
        }
    }
    document.getElementById('invitationPublicUrl').value = activeInvitation.publicUrl;
    document.getElementById('invitationGuestName').textContent = activeInvitation.guestName;
    document.getElementById('invitationGuestPhone').textContent = activeInvitation.phone || 'No phone';
    document.getElementById('invitationGuestId').textContent = activeInvitation.guestUniqueId;
    const invitationStampNameInput = document.getElementById('invitationStampNameInput');
    if (invitationStampNameInput) {
        invitationStampNameInput.checked = button.dataset.stampGuestName === '1';
    }
    updateInvitationMessagePreview();

    const currentLink = document.getElementById('invitationCurrentCardLink');
    const notUploadedNotice = document.getElementById('invitationCardNotUploadedNotice');
    const alreadyUploadedNotice = document.getElementById('invitationCardAlreadyUploadedNotice');
    const cardInputLabel = document.getElementById('invitationCardInputLabel');
    const cardInputHelp = document.getElementById('invitationCardInputHelp');

    if (activeInvitation.cardImageUrl) {
        if (currentLink) {
            currentLink.href = activeInvitation.cardImageUrl;
            currentLink.classList.remove('hidden');
        }
        if (alreadyUploadedNotice) alreadyUploadedNotice.classList.remove('hidden');
        if (notUploadedNotice) notUploadedNotice.classList.add('hidden');
        if (cardInputLabel) cardInputLabel.textContent = 'Replace / Override Card Image (optional)';
        if (cardInputHelp) cardInputHelp.textContent = 'JPG, PNG or WEBP up to {{ \App\Support\Uploads::MAX_CARD_IMAGE_MB }} MB. Uploading a new image will override the current card for this guest.';
        setInvitationImage(activeInvitation.cardImageUrl, 'Uploaded guest card (Ready to send)');
    } else {
        if (currentLink) currentLink.classList.add('hidden');
        if (alreadyUploadedNotice) alreadyUploadedNotice.classList.add('hidden');
        if (notUploadedNotice) notUploadedNotice.classList.remove('hidden');
        if (cardInputLabel) cardInputLabel.textContent = 'Upload Invitation Card Image';
        if (cardInputHelp) cardInputHelp.textContent = 'JPG, PNG or WEBP up to {{ \App\Support\Uploads::MAX_CARD_IMAGE_MB }} MB. Please upload a card image for this guest.';
        setInvitationImage(invitationPreviewData.coverImageUrl, 'Event cover fallback (No guest card uploaded)');
    }

    resetInvitationModalState();
    document.getElementById('invitationModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeInvitationModal() {
    if (sendingInvitation) return;

    document.getElementById('invitationModal').classList.add('hidden');
    document.body.style.overflow = 'auto';
    resetInvitationModalState();
}

function openUploadCardModal(button) {
    activeUploadInvitation = {
        id: button.dataset.invitationId,
        guestName: button.dataset.guestName,
        uploadUrl: button.dataset.uploadUrl,
        cardImageUrl: button.dataset.cardImageUrl || null,
    };

    document.getElementById('uploadCardTypeAuto').textContent = 'By payment (' + capitalize(button.dataset.paidCardType || 'single') + ')';
    document.getElementById('uploadCardTypeInput').value = button.dataset.cardTypeMode || 'auto';
    const uploadStampNameInput = document.getElementById('uploadCardStampNameInput');
    if (uploadStampNameInput) {
        uploadStampNameInput.checked = button.dataset.stampGuestName === '1';
    }

    document.getElementById('uploadCardGuestName').textContent = activeUploadInvitation.guestName;
    document.getElementById('uploadCardForm').action = activeUploadInvitation.uploadUrl;
    document.getElementById('uploadCardFileInput').value = '';

    const currentSection = document.getElementById('uploadCardCurrentSection');
    const currentImg = document.getElementById('uploadCardCurrentImg');
    const newSection = document.getElementById('uploadCardNewPreviewSection');
    const newImg = document.getElementById('uploadCardNewPreviewImg');

    if (activeUploadInvitation.cardImageUrl) {
        currentImg.src = activeUploadInvitation.cardImageUrl;
        currentSection.classList.remove('hidden');
    } else {
        currentImg.removeAttribute('src');
        currentSection.classList.add('hidden');
    }

    newSection.classList.add('hidden');
    newImg.removeAttribute('src');
    if (uploadPreviewObjectUrl) {
        URL.revokeObjectURL(uploadPreviewObjectUrl);
        uploadPreviewObjectUrl = null;
    }

    document.getElementById('uploadCardProgress').classList.add('hidden');
    const submitBtn = document.getElementById('uploadCardSubmitBtn');
    submitBtn.disabled = false;
    submitBtn.classList.remove('opacity-70', 'cursor-not-allowed');
    submitBtn.innerHTML = '<i class="fas fa-cloud-arrow-up mr-2"></i> Upload Card';

    document.getElementById('uploadCardModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeUploadCardModal() {
    if (uploadingCard) return;

    document.getElementById('uploadCardModal').classList.add('hidden');
    document.body.style.overflow = 'auto';
    if (uploadPreviewObjectUrl) {
        URL.revokeObjectURL(uploadPreviewObjectUrl);
        uploadPreviewObjectUrl = null;
    }
}

document.getElementById('uploadCardFileInput')?.addEventListener('change', function (e) {
    const file = e.target.files[0];
    const newSection = document.getElementById('uploadCardNewPreviewSection');
    const newImg = document.getElementById('uploadCardNewPreviewImg');

    if (uploadPreviewObjectUrl) {
        URL.revokeObjectURL(uploadPreviewObjectUrl);
        uploadPreviewObjectUrl = null;
    }

    if (file) {
        uploadPreviewObjectUrl = URL.createObjectURL(file);
        newImg.src = uploadPreviewObjectUrl;
        newSection.classList.remove('hidden');
    } else {
        newSection.classList.add('hidden');
        newImg.removeAttribute('src');
    }
});

document.getElementById('uploadCardForm')?.addEventListener('submit', async function (e) {
    e.preventDefault();
    if (uploadingCard || !activeUploadInvitation) return;

    const form = e.currentTarget;
    const submitBtn = document.getElementById('uploadCardSubmitBtn');
    const progress = document.getElementById('uploadCardProgress');
    const invitationId = activeUploadInvitation.id;
    const guestName = activeUploadInvitation.guestName;

    uploadingCard = true;
    submitBtn.disabled = true;
    submitBtn.classList.add('opacity-70', 'cursor-not-allowed');
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Uploading...';
    progress.classList.remove('hidden');

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
            body: new FormData(form),
        });

        const data = await response.json();

        if (response.ok && data.success) {
            const cardUrl = data.card_image_url || data.invitation?.card_image_url || '';
            updateInvitationThumbnail(invitationId, cardUrl);
            updateCardTypeSelect(invitationId, data.invitation);
            uploadingCard = false;
            closeUploadCardModal();
            showInvitationToast('Card image uploaded for ' + guestName + '!', 'success');
            return;
        }

        const msg = data.errors ? Object.values(data.errors)[0]?.[0] : (data.message || 'Could not upload card image.');
        showInvitationToast(msg, 'warning');
    } catch (err) {
        showInvitationToast('Network error while uploading card.', 'warning');
    } finally {
        uploadingCard = false;
        submitBtn.disabled = false;
        submitBtn.classList.remove('opacity-70', 'cursor-not-allowed');
        submitBtn.innerHTML = '<i class="fas fa-cloud-arrow-up mr-2"></i> Upload Card';
        progress.classList.add('hidden');
    }
});

document.getElementById('invitationTemplateInput')?.addEventListener('change', function () {
    const templateLangInput = document.getElementById('invitationTemplateLanguage');
    if (this.tagName === 'SELECT') {
        const selectedOpt = this.options[this.selectedIndex];
        if (templateLangInput && selectedOpt) {
            templateLangInput.value = selectedOpt.dataset.language || '';
        }
        const langLabel = selectedOpt && selectedOpt.dataset.language ? ' (' + selectedOpt.dataset.language + ')' : '';
        document.getElementById('invitationTemplateName').textContent = 'Template: ' + (this.value.trim() || '') + langLabel;
    } else {
        document.getElementById('invitationTemplateName').textContent = 'Template: ' + (this.value.trim() || invitationPreviewData.templateName);
    }

    updateInvitationMessagePreview();
});

document.getElementById('invitationTemplateInput')?.addEventListener('input', function () {
    if (this.tagName !== 'SELECT') {
        document.getElementById('invitationTemplateName').textContent = 'Template: ' + (this.value.trim() || invitationPreviewData.templateName);
    }

    updateInvitationMessagePreview();
});

document.getElementById('invitationCardInput')?.addEventListener('change', function (event) {
    const file = event.target.files[0];
    const currentLink = document.getElementById('invitationCurrentCardLink');
    const notUploadedNotice = document.getElementById('invitationCardNotUploadedNotice');
    const alreadyUploadedNotice = document.getElementById('invitationCardAlreadyUploadedNotice');

    if (!file) {
        if (activeInvitation?.cardImageUrl) {
            currentLink.classList.remove('hidden');
            if (alreadyUploadedNotice) alreadyUploadedNotice.classList.remove('hidden');
            if (notUploadedNotice) notUploadedNotice.classList.add('hidden');
            setInvitationImage(activeInvitation.cardImageUrl, 'Uploaded guest card (Ready to send)');
        } else {
            currentLink.classList.add('hidden');
            if (alreadyUploadedNotice) alreadyUploadedNotice.classList.add('hidden');
            if (notUploadedNotice) notUploadedNotice.classList.remove('hidden');
            setInvitationImage(invitationPreviewData.coverImageUrl, 'Event cover fallback (No guest card uploaded)');
        }
        return;
    }

    if (invitationPreviewObjectUrl) {
        URL.revokeObjectURL(invitationPreviewObjectUrl);
    }

    invitationPreviewObjectUrl = URL.createObjectURL(file);
    currentLink.classList.add('hidden');
    if (notUploadedNotice) notUploadedNotice.classList.add('hidden');
    if (alreadyUploadedNotice) alreadyUploadedNotice.classList.remove('hidden');
    setInvitationImage(invitationPreviewObjectUrl, activeInvitation?.cardImageUrl ? 'New card to override existing' : 'Selected guest card');
});

document.getElementById('invitationForm')?.addEventListener('submit', async function (event) {
    event.preventDefault();
    if (sendingInvitation || !activeInvitation) return;

    const form = event.currentTarget;
    const submitButton = document.getElementById('invitationSubmitBtn');
    const progress = document.getElementById('invitationSendProgress');
    const progressText = document.getElementById('invitationSendProgressText');
    const guestName = activeInvitation.guestName;
    const invitationId = activeInvitation.id;

    sendingInvitation = true;
    submitButton.disabled = true;
    submitButton.classList.add('opacity-70', 'cursor-not-allowed');
    submitButton.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Sending...';
    progress.classList.remove('hidden');
    progressText.textContent = 'Uploading card and sending invitation...';

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
            body: new FormData(form),
        });

        let data = {};
        try {
            data = await response.json();
        } catch (error) {
            data = {};
        }

        if (response.ok && data.success) {
            updateStatCounters(data.stats);
            updateInvitationRow(invitationId, data);
            sendingInvitation = false;
            closeInvitationModal();
            showInvitationToast('Invitation sent to ' + guestName + '. Refresh later for delivery and RSVP updates.', 'success');
            return;
        }

        const validationMessage = data.errors ? Object.values(data.errors)[0]?.[0] : null;
        progressText.textContent = validationMessage || data.message || 'Could not send this invitation.';
        showInvitationToast(validationMessage || data.message || 'Could not send this invitation.', 'warning');
    } catch (error) {
        progressText.textContent = 'Network error while sending the invitation.';
        showInvitationToast('Network error while sending. Please try again.', 'warning');
    } finally {
        sendingInvitation = false;
        submitButton.disabled = false;
        submitButton.classList.remove('opacity-70', 'cursor-not-allowed');
        submitButton.innerHTML = '<i class="fab fa-whatsapp mr-2"></i> ' + (activeInvitation?.mode === 'resend' ? 'Resend Invitation' : 'Send Invitation');
    }
});

function copyInvitationLink() {
    copyTextToClipboard(document.getElementById('invitationPublicUrl').value);
}

async function copyTextToClipboard(value) {
    if (!value) return;

    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(value);
        } else {
            const input = document.createElement('textarea');
            input.value = value;
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            document.body.removeChild(input);
        }

        showInvitationToast('Invitation link copied.', 'success');
    } catch (error) {
        window.prompt('Copy this invitation link:', value);
    }
}

document.querySelector('tbody')?.addEventListener('click', function (event) {
    const uploadBtn = event.target.closest('.upload-card-btn');
    if (uploadBtn) {
        openUploadCardModal(uploadBtn);
        return;
    }

    const copyButton = event.target.closest('.copy-public-link-btn');
    if (copyButton) {
        copyTextToClipboard(copyButton.dataset.publicUrl);
        return;
    }

    const button = event.target.closest('.prepare-invitation-btn');
    if (!button) return;
    openInvitationModal(button);
});

function sleep(milliseconds) {
    return new Promise(resolve => setTimeout(resolve, milliseconds));
}

document.getElementById('sendAllPendingBtn')?.addEventListener('click', async function () {
    if (sendingAllInvitations) return;

    const button = this;
    const originalHtml = button.innerHTML;
    const progress = document.getElementById('bulkInvitationProgress');
    const progressText = document.getElementById('bulkInvitationProgressText');
    const progressBar = document.getElementById('bulkInvitationProgressBar');
    const stopButton = document.getElementById('stopBulkInvitationsBtn');

    try {
        const response = await fetch(invitationPreviewData.pendingUrl, {
            headers: { 'Accept': 'application/json' },
            cache: 'no-store',
        });
        const data = await response.json();
        const invitations = data.invitations || [];

        if (!invitations.length) {
            showInvitationToast('No pending invitations to send.', 'success');
            return;
        }

        const uploaded = invitations.filter(invitation => invitation.card_image_url).length;
        const fallback = invitations.length - uploaded;
        const confirmation = 'Send invitations to ' + invitations.length + ' pending guests? ' +
            uploaded + ' have uploaded guest cards and ' +
            fallback + ' will use the event cover or default image.';

        const ok = await window.appConfirm({
            title: 'Send Pending Invitations',
            message: confirmation,
            confirmText: 'Send Invitations',
            variant: 'primary',
        });
        if (!ok) return;

        sendingAllInvitations = true;
        stopBulkInvitations = false;
        button.disabled = true;
        button.classList.add('opacity-70', 'cursor-not-allowed');
        button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
        progress.classList.remove('hidden');
        progressBar.style.width = '0%';
        stopButton.disabled = false;
        stopButton.classList.remove('hidden');
        stopButton.textContent = 'Stop after current';

        let sent = 0;
        let failed = 0;
        let processed = 0;
        let balanceMessage = null;

        for (let index = 0; index < invitations.length; index++) {
            if (stopBulkInvitations) break;

            const invitation = invitations[index];
            progressText.textContent = 'Sending ' + (index + 1) + ' of ' + invitations.length + ': ' + invitation.guest_name;

            try {
                const sendResponse = await fetch(invitation.url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({}),
                });

                let result = {};
                try {
                    result = await sendResponse.json();
                } catch (error) {
                    result = {};
                }

                if (result.reason === 'insufficient_balance') {
                    balanceMessage = result.message;
                    break;
                }

                updateStatCounters(result.stats);
                updateInvitationRow(invitation.id, result);

                if (sendResponse.ok && result.success) {
                    sent++;
                } else {
                    failed++;
                }
            } catch (error) {
                failed++;
            }

            processed = index + 1;
            progressBar.style.width = Math.round((processed / invitations.length) * 100) + '%';

            if (index < invitations.length - 1) {
                await sleep(250);
            }
        }

        const stopped = stopBulkInvitations;
        sendingAllInvitations = false;
        stopBulkInvitations = false;
        stopButton.classList.add('hidden');
        button.disabled = false;
        button.classList.remove('opacity-70', 'cursor-not-allowed');
        button.innerHTML = originalHtml;

        progressText.textContent = (stopped ? 'Stopped after ' + processed + ' of ' + invitations.length + '. ' : 'Finished. ') +
            sent + ' sent, ' + failed + ' failed.';
        if (balanceMessage) {
            progressText.textContent = 'Stopped after ' + processed + ' of ' + invitations.length + '. ' + balanceMessage;
            showInvitationToast(balanceMessage + (sent ? ' ' + sent + ' sent before it ran out.' : ''), 'warning');
        } else {
            showInvitationToast(
                (stopped ? 'Stopped. ' : '') + sent + ' invitation' + (sent === 1 ? '' : 's') + ' sent' +
                (failed ? ', ' + failed + ' failed' : '') + '. Refresh later for delivery and RSVP updates.',
                failed ? 'warning' : 'success'
            );
        }

        setTimeout(() => {
            if (!sendingAllInvitations) progress.classList.add('hidden');
        }, 10000);
    } catch (error) {
        sendingAllInvitations = false;
        button.disabled = false;
        button.classList.remove('opacity-70', 'cursor-not-allowed');
        button.innerHTML = originalHtml;
        progress.classList.add('hidden');
        showInvitationToast('Could not load pending invitations. Please try again.', 'warning');
    }
});

document.getElementById('stopBulkInvitationsBtn')?.addEventListener('click', function () {
    if (!sendingAllInvitations) return;

    stopBulkInvitations = true;
    this.disabled = true;
    this.textContent = 'Stopping after current...';
});

window.addEventListener('click', function (event) {
    if (event.target === document.getElementById('invitationModal')) {
        closeInvitationModal();
    }
});

function smsStatusBadge(state, reason) {
    const label = ({ sent: 'Sent', delivered: 'Delivered', read: 'Read', failed: 'Failed' })[state] || 'Pending';
    const badgeClass = ({
        Sent: 'bg-green-100 text-green-700',
        Delivered: 'bg-emerald-100 text-emerald-700',
        Read: 'bg-teal-100 text-teal-700',
        Failed: 'bg-red-100 text-red-700',
    })[label] || 'bg-amber-100 text-amber-700';

    return window.statusBadgeHtml(label, badgeClass, reason);
}

document.addEventListener('submit', async function (event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.classList.contains('invitation-sms-form')) return;
    event.preventDefault();

    const button = form.querySelector('button[type="submit"]');
    if (button.disabled) return;
    if (form.dataset.resend === '1') {
        const resendOk = await window.appConfirm({
            title: 'Resend Invitation SMS',
            message: 'Resend the invitation SMS to ' + form.dataset.guestName + '? It uses 1 SMS from the event balance.',
            confirmText: 'Resend SMS',
            variant: 'warning',
        });
        if (!resendOk) return;
    }

    const statusCell = document.getElementById('sms-status-cell-' + form.dataset.invitationId);
    const originalButtonHtml = button.innerHTML;
    const originalStatusHtml = statusCell?.innerHTML;
    let lastSmsSucceeded = false;

    button.disabled = true;
    button.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    if (statusCell) {
        statusCell.innerHTML = '<span class="text-xs text-surface-400"><i class="fas fa-spinner fa-spin mr-1"></i>Sending SMS...</span>';
    }

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: new FormData(form),
        });

        let data = {};
        try {
            data = await response.json();
        } catch (error) {
            data = {};
        }

        if (statusCell) {
            statusCell.innerHTML = data.status ? smsStatusBadge(data.status.state, data.status.failure_reason) : originalStatusHtml;
        }

        lastSmsSucceeded = !!data.success;
        showInvitationToast(
            data.message || (data.success ? 'SMS sent.' : 'Failed to send SMS.'),
            data.success ? 'success' : 'warning'
        );
    } catch (error) {
        if (statusCell) statusCell.innerHTML = originalStatusHtml;
        showInvitationToast('Failed to send SMS.', 'warning');
    }

    button.disabled = false;
    button.innerHTML = originalButtonHtml;
    if (lastSmsSucceeded) {
        form.dataset.resend = '1';
        button.title = 'Resend invitation SMS';
        button.innerHTML = '<span class="relative inline-flex"><i class="fas fa-inbox"></i><i class="fas fa-rotate-right absolute -bottom-1 -right-2 rounded-full bg-white text-[9px]"></i></span>';
    }
});
</script>
@endpush
