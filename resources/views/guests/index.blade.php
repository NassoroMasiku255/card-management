@extends('layouts.app')

@section('title', 'Guests - ' . $event->name)

@section('content')
@php
    $canSendWhatsApp = auth()->user()->canSendOnEvent($event, \App\Models\Event::CHANNEL_WHATSAPP);
    $canSendSms = auth()->user()->canSendOnEvent($event, \App\Models\Event::CHANNEL_SMS);
    $canOverrideInvitationEligibility = auth()->user()->canOverrideInvitationEligibility($event);
    $accent = $event->card_accent_color ?: '#e11d48';
@endphp

<!-- Breadcrumb -->
<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
    <a href="{{ route('events.show', $event) }}" class="text-sm font-medium text-surface-500 transition hover:text-surface-800">
        <i class="fas fa-arrow-left mr-1.5"></i> Back to {{ $event->name }}
    </a>
    <div class="flex items-center gap-2 text-xs text-surface-400">
        <span class="max-w-[160px] truncate">{{ $event->name }}</span>
        <i class="fas fa-chevron-right text-[8px]"></i>
        <span class="font-medium text-surface-600">Guests</span>
    </div>
</div>

<!-- Header -->
<div class="card-surface mb-6 overflow-hidden border-l-4 border-primary-500">

    <div class="flex flex-col gap-5 p-5 sm:p-6 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0">
            <h1 class="font-display text-2xl font-bold leading-tight text-surface-900 sm:text-3xl">Guests</h1>
            <div class="mt-2.5 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-sm text-surface-600">
                <span><i class="fas fa-calendar mr-1.5 text-surface-400"></i>{{ $event->event_date->format('d M Y') }}</span>
                <span><i class="fas fa-location-dot mr-1.5 text-surface-400"></i>{{ $event->location }}</span>
                <span><i class="fas fa-arrow-down-a-z mr-1.5 text-surface-400"></i>Sorted A–Z</span>
            </div>
        </div>

        <div class="grid w-full shrink-0 grid-cols-2 gap-2 sm:flex sm:w-auto sm:flex-wrap sm:items-center">
            <a href="{{ route('events.guests.create', $event) }}" class="btn btn-primary col-span-2 sm:col-span-1">
                <i class="fas fa-plus"></i> Add Guest
            </a>
            <a href="{{ route('events.guests.export', $event) }}" class="btn btn-outline"
                data-loading-text="Preparing guest export..." data-loading-hint="Your file will download automatically."
                data-loading-timeout="3000">
                <i class="fas fa-download"></i> Export
            </a>
            <a href="{{ route('events.guests.import', $event) }}" class="btn btn-outline">
                <i class="fas fa-file-import"></i> Import
            </a>
        </div>
    </div>

    @include('events.partials.section-nav', ['active' => 'guests'])
</div>

<!-- Guest summary -->
<div class="mb-6 grid grid-cols-2 gap-px overflow-hidden rounded-2xl border border-surface-200 bg-surface-200 shadow-soft lg:grid-cols-4" data-ajax-region="guest-stats">
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Total guests</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900">{{ number_format($summary['total']) }}</p>
        <p class="mt-1 text-xs text-surface-400">On the guest list</p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Invited</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900">{{ number_format($summary['invited']) }}</p>
        <p class="mt-1 text-xs text-surface-400">Invitations delivered</p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Attending</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900">{{ number_format($summary['attending']) }}</p>
        <p class="mt-1 text-xs text-surface-400">Confirmed via RSVP</p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Checked in</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900">{{ number_format($summary['checked_in']) }}</p>
        <p class="mt-1 text-xs text-surface-400">Arrived at the event</p>
    </div>
</div>

<!-- Search & Filter -->
<div class="card-surface mb-5 overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 px-4 pt-4 sm:px-5">
        <div>
            <h2 class="text-sm font-semibold text-surface-900">Find a guest</h2>
            <p class="mt-0.5 text-xs text-surface-500">Search and narrow down the guest list</p>
        </div>
        @if(request()->hasAny(['search', 'per_page', 'card_type', 'payment_status', 'rsvp', 'message_status']))
        <span class="badge bg-primary-50 text-primary-700">Filters active</span>
        @endif
    </div>
    <div class="p-4 sm:px-5">
    <form method="GET" action="{{ route('events.guests.index', $event) }}" class="filter-bar"
        data-live-filter data-loading-text="Filtering guests...">
        <div class="filter-search">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search by name, phone, ID or category..."
                class="input-field !py-2" autocomplete="off">
        </div>
        <select name="per_page" class="input-field !py-2 !w-auto">
            <option value="25" {{ (string) $perPage === '25' ? 'selected' : '' }}>25 per page</option>
            <option value="50" {{ (string) $perPage === '50' ? 'selected' : '' }}>50 per page</option>
            <option value="100" {{ (string) $perPage === '100' ? 'selected' : '' }}>100 per page</option>
            <option value="250" {{ (string) $perPage === '250' ? 'selected' : '' }}>250 per page</option>
            <option value="all" {{ (string) $perPage === 'all' ? 'selected' : '' }}>Show all guests</option>
        </select>
        <select name="card_type" class="input-field !py-2 !w-auto">
            <option value="">All Card Types</option>
            <option value="single" {{ request('card_type') === 'single' ? 'selected' : '' }}>Single</option>
            <option value="double" {{ request('card_type') === 'double' ? 'selected' : '' }}>Double</option>
        </select>
        <select name="payment_status" class="input-field !py-2 !w-auto">
            <option value="">All Payment Status</option>
            @foreach(['paid' => 'Paid', 'partial' => 'Partial', 'unpaid' => 'Unpaid', 'overpaid' => 'Overpaid'] as $value => $label)
            <option value="{{ $value }}" {{ request('payment_status') === $value ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        <select name="rsvp" class="input-field !py-2 !w-auto">
            <option value="">All RSVP</option>
            <option value="attending" {{ request('rsvp') === 'attending' ? 'selected' : '' }}>Nitahudhuria</option>
            <option value="not_attending" {{ request('rsvp') === 'not_attending' ? 'selected' : '' }}>Sitahudhuria</option>
            <option value="pending" {{ request('rsvp') === 'pending' ? 'selected' : '' }}>Pending</option>
        </select>
        <select name="message_status" class="input-field !py-2 !w-auto">
            <option value="">All WhatsApp Status</option>
            @foreach(['pending' => 'Pending', 'sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Read'] as $value => $label)
            <option value="{{ $value }}" {{ request('message_status') === $value ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-primary btn-sm">
            <i class="fas fa-magnifying-glass"></i> Filter
        </button>
        @if(request()->hasAny(['search', 'per_page', 'card_type', 'payment_status', 'rsvp', 'message_status']))
        <a href="{{ route('events.guests.index', $event) }}" class="text-surface-500 hover:text-surface-700 text-sm">Clear</a>
        @endif
    </form>
    </div>
</div>

@if($canSendWhatsApp || $canSendSms)
<div id="guestBulkBar" class="hidden card-surface mb-5 px-4 py-3 sm:px-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="flex items-center gap-2 text-sm text-surface-700">
            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-green-100 text-xs font-bold text-green-700"><span id="guestSelectedCount">0</span></span>
            guests selected
        </p>
        <div class="flex flex-wrap items-center gap-2.5">
            @if($canSendWhatsApp)
            <button type="button" id="bulkWhatsAppBtn" class="btn btn-success btn-sm">
                <i class="fab fa-whatsapp"></i> Send WhatsApp to selected
            </button>
            @endif
            @if($canSendSms)
            <button type="button" id="bulkSmsBtn" class="btn btn-primary btn-sm">
                <i class="fas fa-comment-sms"></i> Send Normal SMS to selected
            </button>
            @endif
            <button type="button" id="clearGuestSelection" class="text-sm text-surface-500 hover:text-surface-700">Clear</button>
        </div>
    </div>
</div>
@endif

<div class="card-surface overflow-hidden" data-ajax-region="guest-list">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-surface-100 px-5 py-4 sm:px-6">
        <div>
            <h2 class="text-sm font-semibold text-surface-900">Guest list</h2>
            <p class="mt-0.5 text-xs text-surface-500">Payments, RSVP replies and message delivery at a glance</p>
        </div>
        <span class="badge bg-surface-100 text-surface-600">
            {{ $guests instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? number_format($guests->total()) : number_format($guests->count()) }} guests
        </span>
    </div>
    @if($guests->isEmpty())
    <div class="px-6 py-12 text-center">
        <p class="text-sm font-medium text-surface-700">No guests found</p>
        <p class="mt-1 text-xs text-surface-500">Add guests manually or import them from Excel to get started.</p>
        <div class="mt-4 flex flex-wrap justify-center gap-2">
            <a href="{{ route('events.guests.create', $event) }}" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Add guest</a>
            <a href="{{ route('events.guests.import', $event) }}" class="btn btn-outline btn-sm"><i class="fas fa-file-import"></i> Import list</a>
        </div>
    </div>
    @else
    <div class="overflow-x-auto responsive-table-wrap">
        <table class="w-full responsive-table">
            <thead>
                <tr class="border-b border-surface-100">
                    @if($canSendWhatsApp || $canSendSms)
                    <th class="py-2.5 pl-5 pr-2 text-left sm:pl-6">
                        <input type="checkbox" id="selectAllGuests" class="h-4 w-4 rounded border-surface-300 text-green-600 focus:ring-green-500" title="Select all guests shown">
                    </th>
                    @endif
                    <th class="whitespace-nowrap px-3 py-2.5 text-left text-xs font-medium text-surface-500">Guest</th>
                    <th class="whitespace-nowrap px-3 py-2.5 text-left text-xs font-medium text-surface-500">Phone</th>
                    <th class="whitespace-nowrap px-3 py-2.5 text-left text-xs font-medium text-surface-500">Card</th>
                    <th class="whitespace-nowrap px-3 py-2.5 text-left text-xs font-medium text-surface-500">Payment</th>
                    <th class="whitespace-nowrap px-3 py-2.5 text-left text-xs font-medium text-surface-500">RSVP</th>
                    <th class="whitespace-nowrap px-3 py-2.5 text-left text-xs font-medium text-surface-500">WhatsApp</th>
                    <th class="whitespace-nowrap px-3 py-2.5 text-left text-xs font-medium text-surface-500">SMS</th>
                    <th class="whitespace-nowrap px-3 py-2.5 text-left text-xs font-medium text-surface-500">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-surface-100">
                @foreach($guests as $guest)
                @php
                    $initials = collect(preg_split('/\s+/', trim($guest->full_name)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
                    $pledgedAmount = (float) $guest->amount_contributed;
                    $paidAmount = (float) $guest->paid_amount;
                    $paymentRate = $pledgedAmount > 0 ? (int) min(100, round(($paidAmount / $pledgedAmount) * 100)) : ($paidAmount > 0 ? 100 : 0);
                    $progressTone = $guest->balance > 0 ? 'bg-amber-500' : 'bg-green-500';
                    $pledgedCardType = $event->cardTypeForAmount($pledgedAmount);
                @endphp
                <tr class="transition hover:bg-surface-50" id="guest-row-{{ $guest->id }}">
                    @if($canSendWhatsApp || $canSendSms)
                    <td class="py-3 pl-5 pr-2 sm:pl-6 mobile-select" data-label="">
                        <input type="checkbox" class="guest-checkbox h-4 w-4 rounded border-surface-300 text-green-600 focus:ring-green-500"
                            value="{{ $guest->id }}" data-fully-paid="{{ $guest->isFullyPaid() ? 1 : 0 }}" aria-label="Select {{ $guest->full_name }}">
                    </td>
                    @endif
                    <td class="px-3 py-3" data-label="Guest">
                        <div class="flex items-center gap-3">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-surface-100 text-[11px] font-semibold text-surface-600">{{ $initials }}</div>
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-surface-900 lg:whitespace-nowrap">{{ $guest->full_name }}</div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-surface-400">
                                    <span class="font-mono">{{ $guest->unique_id }}</span>
                                    @if($guest->category)<span><i class="fas fa-tag mr-1 text-[9px]"></i>{{ $guest->category }}</span>@endif
                                    @if($guest->table_number)<span><i class="fas fa-chair mr-1 text-[9px]"></i>Table {{ $guest->table_number }}</span>@endif
                                </div>
                            </div>
                        </div>
                    </td>
                    <td class="px-3 py-3 text-sm text-surface-600" data-label="Phone">
                        @if($guest->phone_number)
                        <a href="tel:{{ $guest->phone_number }}" class="whitespace-nowrap transition hover:text-primary-600">
                            {{ $guest->phone_number }}
                        </a>
                        @else
                        <span class="text-surface-300">—</span>
                        @endif
                    </td>
                    <td class="px-3 py-3" data-label="Card">
                        <span class="badge {{ $pledgedCardType === 'double' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700' }}">
                            {{ ucfirst($pledgedCardType) }}
                        </span>
                    </td>
                    <td class="px-3 py-3" data-label="Payment">
                        <div class="min-w-[140px]">
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="font-semibold text-surface-900">{{ number_format($paidAmount) }}</span>
                                <span class="text-surface-400">/ {{ number_format($pledgedAmount) }} TZS</span>
                            </div>
                            <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-surface-100">
                                <div class="h-full rounded-full {{ $progressTone }}" style="width: {{ $paymentRate }}%;"></div>
                            </div>
                            <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                <span class="badge {{ $guest->payment_status_badge_class }}">{{ $guest->payment_status_label }}</span>
                                @if($guest->invitation_eligible_override)
                                <span class="badge bg-emerald-100 text-emerald-700" title="Manually approved to receive an invitation">Manual Invite</span>
                                @endif
                                @if($guest->balance > 0)
                                <span class="text-[10px] font-medium text-red-500">Bal. {{ number_format($guest->balance) }}</span>
                                @elseif($guest->balance < 0)
                                <span class="text-[10px] font-medium text-blue-500">Extra {{ number_format(abs($guest->balance)) }}</span>
                                @endif
                            </div>
                        </div>
                    </td>
                    <td class="px-3 py-3" data-label="RSVP">
                        @if($guest->invitation)
                        <span class="badge gap-1.5
                            {{ $guest->invitation->rsvp_status === 'attending' ? 'bg-green-100 text-green-700' : '' }}
                            {{ $guest->invitation->rsvp_status === 'not_attending' ? 'bg-red-100 text-red-700' : '' }}
                            {{ $guest->invitation->rsvp_status === 'pending' ? 'bg-amber-100 text-amber-700' : '' }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $guest->invitation->rsvp_status === 'attending' ? 'bg-green-500' : ($guest->invitation->rsvp_status === 'not_attending' ? 'bg-red-500' : 'bg-amber-500') }}"></span>
                            {{ $guest->invitation->rsvp_status === 'attending' ? 'Nitahudhuria' : ($guest->invitation->rsvp_status === 'not_attending' ? 'Sitahudhuria' : 'Pending') }}
                        </span>
                        @else
                        <span class="text-xs text-surface-300">No invitation</span>
                        @endif
                    </td>
                    <td class="px-3 py-3" id="whatsapp-status-cell-{{ $guest->id }}" data-label="WhatsApp Message">
                        @if($guest->latestWhatsAppMessage)
                        <span class="badge {{ $guest->latestWhatsAppMessage->simple_status_badge_class }}">{{ $guest->latestWhatsAppMessage->simple_status_label }}</span>
                        @else
                        <span class="badge bg-amber-100 text-amber-700">Pending</span>
                        @endif
                    </td>
                    <td class="px-3 py-3" id="sms-status-cell-{{ $guest->id }}" data-label="SMS Message">
                        @if($guest->latestSmsMessage)
                        <span class="badge {{ $guest->latestSmsMessage->simple_status_badge_class }}">{{ $guest->latestSmsMessage->simple_status_label }}</span>
                        @else
                        <span class="badge bg-amber-100 text-amber-700">Pending</span>
                        @endif
                    </td>
                    <td class="px-3 py-3 mobile-actions" data-label="">
                        <div class="flex items-center gap-0.5">
                            <button type="button"
                                onclick="openPaymentModal(this)"
                                data-url="{{ route('events.guests.payments.store', [$event, $guest]) }}"
                                data-name="{{ $guest->full_name }}"
                                data-pledged="{{ number_format($guest->amount_contributed) }}"
                                data-paid="{{ number_format($guest->paid_amount) }}"
                                data-balance="{{ number_format($guest->balance) }}"
                                class="icon-action text-amber-600 hover:bg-amber-50 hover:text-amber-700" title="Record Payment">
                                <i class="fas fa-hand-holding-dollar"></i>
                            </button>
                            @if($canSendWhatsApp)
                            <button type="button"
                                onclick="openWhatsAppModal('{{ $guest->id }}', @js($guest->full_name), {{ $guest->isFullyPaid() ? 'true' : 'false' }})"
                                data-guest-id="{{ $guest->id }}"
                                data-guest-name="{{ $guest->full_name }}"
                                class="icon-action text-green-600 hover:bg-green-50 hover:text-green-700" title="Send WhatsApp">
                                <i class="fab fa-whatsapp text-lg"></i>
                            </button>
                            @endif
                            @if($canSendSms)
                            <button type="button"
                                onclick="openSmsModal('{{ $guest->id }}', @js($guest->full_name), {{ $guest->isFullyPaid() ? 'true' : 'false' }})"
                                class="icon-action text-blue-600 hover:bg-blue-50 hover:text-blue-700" title="Send normal SMS">
                                <i class="fas fa-inbox"></i>
                            </button>
                            @endif
                            @if($canOverrideInvitationEligibility)
                            <form method="POST" action="{{ route('events.guests.invitation-eligibility', [$event, $guest]) }}" data-ajax
                                data-loading-text="Updating invitation eligibility..." data-loading-hint="Updating guest invitation access."
                                data-confirm="{{ $guest->invitation_eligible_override ? 'Remove manual invitation eligibility for ' . $guest->full_name . '?' : 'Mark ' . $guest->full_name . ' as eligible to receive an invitation even without minimum payment?' }}"
                                data-confirm-title="{{ $guest->invitation_eligible_override ? 'Remove Manual Eligibility' : 'Mark Eligible for Invitation' }}"
                                data-confirm-button="{{ $guest->invitation_eligible_override ? 'Remove Override' : 'Mark Eligible' }}"
                                data-confirm-variant="{{ $guest->invitation_eligible_override ? 'warning' : 'primary' }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="invitation_eligible_override" value="{{ $guest->invitation_eligible_override ? 0 : 1 }}">
                                <button type="submit"
                                    class="icon-action {{ $guest->invitation_eligible_override ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' : 'text-surface-500 hover:bg-emerald-50 hover:text-emerald-700' }}"
                                    title="{{ $guest->invitation_eligible_override ? 'Remove Manual Invitation Override' : 'Mark Eligible for Invitation (Override)' }}">
                                    <i class="fas {{ $guest->invitation_eligible_override ? 'fa-envelope-circle-check' : 'fa-envelope-open-text' }}"></i>
                                </button>
                            </form>
                            @endif
                            <a href="{{ route('events.guests.edit', [$event, $guest]) }}" class="icon-action text-blue-600 hover:bg-blue-50 hover:text-blue-700" title="Edit">
                                <i class="fas fa-pen"></i>
                            </a>
                            <form method="POST" action="{{ route('events.guests.destroy', [$event, $guest]) }}" data-ajax
                                data-loading-text="Removing guest..." data-loading-hint="Updating the guest list."
                                data-confirm="Remove {{ $guest->full_name }} from the guest list? This action cannot be undone."
                                data-confirm-title="Remove Guest"
                                data-confirm-button="Remove"
                                data-confirm-variant="danger">
                                @csrf @method('DELETE')
                                <button type="submit" class="icon-action is-danger text-red-500 hover:bg-red-50 hover:text-red-700" title="Remove">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="border-t border-surface-100 px-5 py-3.5 sm:px-6">
        @if($guests instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-surface-400">
                Showing {{ $guests->firstItem() }}–{{ $guests->lastItem() }} of {{ $guests->total() }} guests
            </p>
            {{ $guests->links() }}
        </div>
        @else
        <p class="text-xs text-surface-400">Showing all {{ $guests->count() }} guests</p>
        @endif
    </div>
    @endif
</div>

@if($canSendWhatsApp)
<!-- WhatsApp Message Modal -->
<div id="whatsappModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="bg-white rounded-t-2xl sm:rounded-xl shadow-xl w-full max-w-md max-h-[92dvh] flex flex-col overflow-hidden animate-fade-in">
        <div class="px-6 py-4 border-b border-surface-100 flex shrink-0 items-center justify-between">
            <h3 id="whatsappModalTitle" class="font-display font-bold text-lg text-surface-900">Send WhatsApp Message</h3>
            <button type="button" onclick="cancelWhatsAppModal()" class="text-surface-400 hover:text-surface-600" title="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="whatsappForm" method="POST" action="" data-no-loading class="flex min-h-0 flex-col"
            data-loading-text="Sending WhatsApp message..." data-loading-hint="Contacting WhatsApp, please wait.">
            @csrf
            <div class="p-5 sm:p-6 space-y-4 overflow-y-auto">
                <div>
                    <p class="text-sm text-surface-600 mb-4">
                        Sending message to: <span id="modalGuestName" class="font-bold"></span>
                    </p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-surface-700 mb-1">Message Type</label>
                    <select name="message_type" id="messageType" required class="input-field" onchange="syncTemplateName()">
                        <option value="invitation">Invitation Message</option>
                        <option value="reminder" id="whatsappReminderOption">Reminder Message</option>
                        <option value="other">Other Message</option>
                    </select>
                    <p id="whatsappPaidNote" class="mt-1 hidden text-xs text-green-700"><i class="fas fa-circle-check mr-1"></i>Already paid in full, so reminders are turned off.</p>
                    <p id="whatsappBulkPaidNote" class="mt-1 hidden text-xs text-green-700"></p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-surface-700 mb-1">WhatsApp Template</label>
                    @if(!empty($whatsappTemplates) && $whatsappTemplates->isNotEmpty())
                    <select name="template_name" id="templateName" required class="input-field" onchange="syncTemplateLanguage()">
                        @foreach($whatsappTemplates as $tmpl)
                        <option value="{{ $tmpl->name }}" data-language="{{ $tmpl->language }}" data-category="{{ $tmpl->category }}" {{ ($tmpl->name === config('services.whatsapp.template_name')) ? 'selected' : '' }}>
                            {{ $tmpl->name }} ({{ $tmpl->language }}) @if($tmpl->status !== 'APPROVED') [{{ $tmpl->status }}] @endif
                        </option>
                        @endforeach
                    </select>
                    <input type="hidden" name="template_language" id="templateLanguage" value="{{ $whatsappTemplates->firstWhere('name', config('services.whatsapp.template_name'))?->language ?? $whatsappTemplates->first()?->language ?? config('services.whatsapp.template_language') }}">
                    @else
                    <input type="text" name="template_name" id="templateName" required value="{{ config('services.whatsapp.template_name') }}"
                        placeholder="e.g. wedding_reminder" class="input-field">
                    <input type="hidden" name="template_language" id="templateLanguage" value="{{ config('services.whatsapp.template_language') }}">
                    @endif
                    <p class="text-[10px] text-surface-400 mt-1" id="templateHint">
                        Invitation templates need 5 body parameters: guest name, event name, event date, hall & location and time, plus a URL button using the guest invitation code.
                    </p>
                    <p id="reminderHint" class="text-[10px] text-surface-400 mt-1 hidden">
                        Reminder body: guest name, contribution amount, event name and the payment details configured in
                        <code>WHATSAPP_REMINDER_PAYMENT_DETAILS</code>.
                    </p>
                </div>
                <div id="whatsappSendProgress" class="hidden rounded-lg bg-surface-50 p-3">
                    <div class="flex items-center justify-between gap-3 text-xs text-surface-500">
                        <span id="whatsappProgressText">Preparing...</span>
                        <span>Keep this page open</span>
                    </div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-surface-200">
                        <div id="whatsappProgressBar" class="h-full rounded-full bg-green-500 transition-all" style="width: 0%"></div>
                    </div>
                </div>
            </div>
            <div class="px-5 sm:px-6 py-4 bg-surface-50 border-t border-surface-100 flex shrink-0 justify-end gap-3">
                <button type="button" id="whatsappCancelBtn" onclick="cancelWhatsAppModal()" class="btn btn-outline">Cancel</button>
                <button type="submit" id="whatsappSubmitBtn" class="btn btn-primary">
                    <i class="fab fa-whatsapp mr-2"></i> Send Message
                </button>
            </div>
        </form>
    </div>
</div>
@endif

@if($canSendSms)
<div id="smsModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="bg-white rounded-t-2xl sm:rounded-xl shadow-xl w-full max-w-md max-h-[92dvh] flex flex-col overflow-hidden animate-fade-in">
        <div class="px-6 py-4 border-b border-surface-100 flex shrink-0 items-center justify-between">
            <h3 id="smsModalTitle" class="font-display font-bold text-lg text-surface-900">Send Normal SMS</h3>
            <button type="button" onclick="cancelSmsModal()" class="text-surface-400 hover:text-surface-600" title="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="smsForm" class="flex min-h-0 flex-col" data-no-loading>
            @csrf
            <input type="hidden" id="smsGuestId">
            <div class="p-5 sm:p-6 space-y-4 overflow-y-auto">
                <p class="text-sm text-surface-600">Sending SMS to: <span id="smsGuestName" class="font-bold"></span></p>
                <div>
                    <label for="smsMessageType" class="block text-sm font-medium text-surface-700 mb-1">Message Type</label>
                    <select id="smsMessageType" name="message_type" required class="input-field" onchange="syncSmsTemplateSelect()">
                        <option value="reminder" id="smsReminderOption">Reminder</option>
                        <option value="invitation">Invitation</option>
                        <option value="event_thank_you">Post-event thank-you</option>
                        <option value="custom">Custom / General</option>
                    </select>
                    <p id="smsPaidNote" class="mt-1 hidden text-xs text-green-700"><i class="fas fa-circle-check mr-1"></i>Already paid in full, so reminders are turned off for this guest.</p>
                    <p id="smsBulkPaidNote" class="mt-1 hidden text-xs text-surface-500"></p>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="smsTemplateSelect" class="block text-sm font-medium text-surface-700">SMS Template</label>
                        @if(auth()->user()->isAdmin())
                        <a href="{{ route('admin.sms-templates.index') }}" class="text-xs font-medium text-primary-600 hover:text-primary-700">
                            <i class="fas fa-pen-to-square mr-0.5"></i> Manage templates
                        </a>
                        @endif
                    </div>
                    <select id="smsTemplateSelect" name="sms_template_id" class="input-field" onchange="updateSmsTemplatePreview()">
                        @foreach($smsTemplates as $tpl)
                        <option value="{{ $tpl->id }}" data-type="{{ $tpl->message_type }}" data-default="{{ $tpl->is_default ? '1' : '0' }}" data-body="{{ $tpl->body }}">
                            {{ $tpl->label }} ({{ $tpl->type_label }})
                        </option>
                        @endforeach
                    </select>
                    <div id="smsTemplatePreviewWrap" class="mt-2 rounded-lg border border-surface-200 bg-surface-50 p-3">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-surface-400 mb-1">Template Preview</p>
                        <p id="smsTemplatePreview" class="whitespace-pre-line text-xs leading-relaxed text-surface-600"></p>
                    </div>
                </div>
                <div id="smsSendProgress" class="hidden space-y-2 rounded-lg border border-surface-200 bg-surface-50 p-3">
                    <div class="flex items-center justify-between text-xs font-medium text-surface-600">
                        <span id="smsProgressLabel"><i class="fas fa-spinner fa-spin mr-1"></i> Sending SMS...</span>
                        <span id="smsProgressCount"></span>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-surface-200">
                        <div id="smsProgressBar" class="h-full rounded-full bg-blue-500 transition-all" style="width: 0%"></div>
                    </div>
                </div>
            </div>
            <div class="px-5 sm:px-6 py-4 bg-surface-50 border-t border-surface-100 flex shrink-0 justify-end gap-3">
                <button type="button" id="smsCancelBtn" onclick="cancelSmsModal()" class="btn btn-outline">Cancel</button>
                <button type="submit" id="smsSubmitBtn" class="btn btn-primary">
                    <i class="fas fa-comment-sms mr-2"></i> Send SMS
                </button>
            </div>
        </form>
    </div>
</div>
@endif

<!-- Payment Modal -->
<div id="paymentModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-end sm:items-center justify-center p-0 sm:p-4">
    <div class="bg-white rounded-t-2xl sm:rounded-xl shadow-xl w-full max-w-md max-h-[92dvh] flex flex-col overflow-hidden animate-fade-in">
        <div class="px-6 py-4 border-b border-surface-100 flex shrink-0 items-center justify-between">
            <h3 class="font-display font-bold text-lg text-surface-900">Record Payment</h3>
            <button onclick="closePaymentModal()" class="text-surface-400 hover:text-surface-600">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="paymentForm" method="POST" action="" class="flex min-h-0 flex-col" data-ajax data-ajax-reset data-ajax-success="closePaymentModal"
            data-loading-text="Recording payment..." data-loading-hint="Updating the guest balance.">
            @csrf
            <div class="p-5 sm:p-6 space-y-4 overflow-y-auto">
                <div>
                    <p class="text-sm text-surface-600">
                        Recording payment for: <span id="paymentGuestName" class="font-bold text-surface-900"></span>
                    </p>
                    <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                        <div class="bg-surface-50 rounded-lg p-2">
                            <div class="text-[10px] uppercase tracking-wide text-surface-400">Pledged</div>
                            <div id="paymentPledged" class="text-sm font-bold text-surface-900"></div>
                        </div>
                        <div class="bg-surface-50 rounded-lg p-2">
                            <div class="text-[10px] uppercase tracking-wide text-surface-400">Paid</div>
                            <div id="paymentPaid" class="text-sm font-bold text-green-600"></div>
                        </div>
                        <div class="bg-surface-50 rounded-lg p-2">
                            <div class="text-[10px] uppercase tracking-wide text-surface-400">Balance</div>
                            <div id="paymentBalance" class="text-sm font-bold text-red-500"></div>
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-surface-700 mb-1">Amount (TZS) *</label>
                        <input type="number" name="amount" min="1" step="0.01" required class="input-field" placeholder="e.g. 50000">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-surface-700 mb-1">Method *</label>
                        <select name="method" required class="input-field">
                            <option value="cash">Cash</option>
                            <option value="mobile_money">Mobile Money</option>
                            <option value="bank">Bank Transfer</option>
                            <option value="cheque">Cheque</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-surface-700 mb-1">Payment Date *</label>
                        <input type="date" name="paid_at" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required class="input-field">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-surface-700 mb-1">Reference</label>
                        <input type="text" name="reference" class="input-field" placeholder="Receipt no.">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-surface-700 mb-1">Notes</label>
                    <textarea name="notes" rows="2" class="input-field" placeholder="Optional payment note"></textarea>
                </div>
            </div>
            <div class="px-5 sm:px-6 py-4 bg-surface-50 border-t border-surface-100 flex shrink-0 justify-end gap-3">
                <button type="button" onclick="closePaymentModal()" class="btn btn-outline">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-hand-holding-dollar mr-2"></i> Record Payment
                </button>
            </div>
        </form>
    </div>
</div>

<div id="guestToast" class="hidden fixed bottom-24 right-4 z-[70] max-w-sm rounded-xl px-5 py-3 text-sm font-medium text-white shadow-2xl md:bottom-5 md:right-5"></div>

<script>
    const sendMessageUrlBase = @json(url('/events/'.$event->id.'/guests'));
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    let pendingGuestIds = [];
    let sendingMessages = false;
    let stopMessageSend = false;
    let guestToastTimer = null;

    const templateDefaults = {
        invitation: @json(config('services.whatsapp.template_name')),
        reminder: @json(config('services.whatsapp.reminder_template_name')),
        other: ''
    };

    const templateLanguageDefaults = {
        invitation: @json(config('services.whatsapp.template_language')),
        reminder: @json(config('services.whatsapp.reminder_template_language')),
        other: @json(config('services.whatsapp.template_language'))
    };

    function syncTemplateLanguage() {
        const select = document.getElementById('templateName');
        const langInput = document.getElementById('templateLanguage');
        if (select && select.tagName === 'SELECT' && langInput) {
            const opt = select.options[select.selectedIndex];
            langInput.value = opt ? (opt.dataset.language || '') : '';
        }
    }

    function syncTemplateName() {
        const type = document.getElementById('messageType').value;
        const input = document.getElementById('templateName');
        const reminderHint = document.getElementById('reminderHint');
        const templateHint = document.getElementById('templateHint');

        if (input.tagName === 'SELECT') {
            const targetName = templateDefaults[type];
            let matched = false;
            if (targetName) {
                for (let i = 0; i < input.options.length; i++) {
                    if (input.options[i].value === targetName) {
                        input.selectedIndex = i;
                        matched = true;
                        break;
                    }
                }
            }
            if (!matched && type === 'reminder') {
                for (let i = 0; i < input.options.length; i++) {
                    if (input.options[i].value.toLowerCase().includes('reminder')) {
                        input.selectedIndex = i;
                        matched = true;
                        break;
                    }
                }
            }
            syncTemplateLanguage();
        } else {
            if (type !== 'other') {
                input.value = templateDefaults[type] || '';
            }
            document.getElementById('templateLanguage').value = templateLanguageDefaults[type] || templateLanguageDefaults.invitation;
        }

        reminderHint.classList.toggle('hidden', type !== 'reminder');
        templateHint.classList.toggle('hidden', type === 'reminder');
    }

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

    function renderMessageStatus(status) {
        const label = ({
            queued: 'Pending',
            accepted: 'Sent',
            sent: 'Sent',
            delivered: 'Delivered',
            read: 'Read',
            failed: 'Pending',
        })[status?.state] || 'Pending';
        const badgeClass = ({
            Pending: 'bg-amber-100 text-amber-700',
            Sent: 'bg-green-100 text-green-700',
            Delivered: 'bg-emerald-100 text-emerald-700',
            Read: 'bg-teal-100 text-teal-700',
        })[label];

        return '<span class="badge ' + badgeClass + '">' + label + '</span>';
    }

    function showGuestToast(message, type) {
        const toast = document.getElementById('guestToast');
        if (!toast) return;

        clearTimeout(guestToastTimer);
        toast.className = 'fixed bottom-24 right-4 z-[70] max-w-sm rounded-xl px-5 py-3 text-sm font-medium text-white shadow-2xl md:bottom-5 md:right-5 ' +
            (type === 'warning' ? 'bg-amber-600' : 'bg-green-600');
        toast.textContent = message;
        toast.classList.remove('hidden');
        guestToastTimer = setTimeout(() => toast.classList.add('hidden'), 9000);
    }

    function resetWhatsAppProgress() {
        document.getElementById('whatsappSendProgress').classList.add('hidden');
        document.getElementById('whatsappProgressBar').style.width = '0%';
        document.getElementById('whatsappProgressText').textContent = 'Preparing...';
        document.getElementById('whatsappCancelBtn').textContent = 'Cancel';
    }

    function setReminderAvailable(option, available, note) {
        if (!option) return;
        option.disabled = !available;
        option.textContent = option.dataset.label || (option.dataset.label = option.textContent);
        if (!available) option.textContent += ' (already paid)';
        note?.classList.toggle('hidden', available);
    }

    function openWhatsAppModal(guestId, guestName, fullyPaid) {
        const modal = document.getElementById('whatsappModal');
        const nameSpan = document.getElementById('modalGuestName');

        pendingGuestIds = [String(guestId)];
        document.getElementById('whatsappModalTitle').textContent = 'Send WhatsApp Message';
        nameSpan.textContent = guestName;
        document.getElementById('messageType').value = 'invitation';
        setReminderAvailable(document.getElementById('whatsappReminderOption'), !fullyPaid, document.getElementById('whatsappPaidNote'));
        document.getElementById('whatsappBulkPaidNote').classList.add('hidden');
        resetWhatsAppProgress();
        syncTemplateName();

        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    let pendingSmsGuestIds = [];
    let sendingSmsMessages = false;
    let stopSmsSend = false;

    function syncSmsTemplateSelect() {
        const typeSelect = document.getElementById('smsMessageType');
        const templateSelect = document.getElementById('smsTemplateSelect');
        if (!typeSelect || !templateSelect) return;

        const chosenType = typeSelect.value;
        const options = Array.from(templateSelect.options);
        const defaultMatch = options.find(opt => opt.dataset.type === chosenType && opt.dataset.default === '1');
        const anyMatch = options.find(opt => opt.dataset.type === chosenType);

        if (defaultMatch) {
            templateSelect.value = defaultMatch.value;
        } else if (anyMatch) {
            templateSelect.value = anyMatch.value;
        }

        updateSmsTemplatePreview();
    }

    function updateSmsTemplatePreview() {
        const templateSelect = document.getElementById('smsTemplateSelect');
        const previewEl = document.getElementById('smsTemplatePreview');
        const wrapEl = document.getElementById('smsTemplatePreviewWrap');
        if (!templateSelect || !previewEl || !wrapEl) return;

        const selected = templateSelect.options[templateSelect.selectedIndex];
        const body = selected?.dataset?.body || '';
        previewEl.textContent = body;
        wrapEl.classList.toggle('hidden', !body);
    }

    function resetSmsProgress() {
        document.getElementById('smsSendProgress')?.classList.add('hidden');
        const bar = document.getElementById('smsProgressBar');
        if (bar) bar.style.width = '0%';
        const count = document.getElementById('smsProgressCount');
        if (count) count.textContent = '';
        const cancelBtn = document.getElementById('smsCancelBtn');
        if (cancelBtn) cancelBtn.textContent = 'Cancel';
    }

    function openSmsModal(guestId, guestName, fullyPaid) {
        pendingSmsGuestIds = [String(guestId)];
        document.getElementById('smsGuestId').value = guestId;
        document.getElementById('smsModalTitle').textContent = 'Send Normal SMS';
        document.getElementById('smsGuestName').textContent = guestName;
        document.getElementById('smsMessageType').value = fullyPaid ? 'invitation' : 'reminder';
        setReminderAvailable(document.getElementById('smsReminderOption'), !fullyPaid, document.getElementById('smsPaidNote'));
        document.getElementById('smsBulkPaidNote')?.classList.add('hidden');
        resetSmsProgress();
        syncSmsTemplateSelect();
        document.getElementById('smsModal').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function openBulkSmsModal() {
        const ids = Array.from(document.querySelectorAll('.guest-checkbox:checked')).map(checkbox => checkbox.value);
        if (!ids.length) return;

        pendingSmsGuestIds = ids;
        document.getElementById('smsGuestId').value = ids[0];
        document.getElementById('smsModalTitle').textContent = 'Send Normal SMS to ' + ids.length + ' guests';
        document.getElementById('smsGuestName').textContent = ids.length + ' selected guests';
        const paidCount = document.querySelectorAll('.guest-checkbox:checked[data-fully-paid="1"]').length;
        document.getElementById('smsMessageType').value = paidCount === ids.length ? 'invitation' : 'reminder';
        setReminderAvailable(document.getElementById('smsReminderOption'), paidCount < ids.length, document.getElementById('smsPaidNote'));
        const bulkNote = document.getElementById('smsBulkPaidNote');
        if (bulkNote) {
            bulkNote.textContent = paidCount + ' of the selected guests ' + (paidCount === 1 ? 'has' : 'have') + ' already paid in full and will be skipped for reminders.';
            bulkNote.classList.toggle('hidden', !paidCount || paidCount === ids.length);
        }
        resetSmsProgress();
        syncSmsTemplateSelect();
        document.getElementById('smsModal').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeSmsModal() {
        document.getElementById('smsModal').classList.add('hidden');
        document.body.style.overflow = 'auto';
    }

    function cancelSmsModal() {
        if (sendingSmsMessages) {
            stopSmsSend = true;
            document.getElementById('smsCancelBtn').textContent = 'Stopping after current...';
            return;
        }

        closeSmsModal();
    }

    function openBulkWhatsAppModal() {
        const ids = Array.from(document.querySelectorAll('.guest-checkbox:checked')).map(checkbox => checkbox.value);
        if (!ids.length) return;

        pendingGuestIds = ids;
        document.getElementById('whatsappModalTitle').textContent = 'Send WhatsApp to ' + ids.length + ' guests';
        document.getElementById('modalGuestName').textContent = ids.length + ' selected guests';
        document.getElementById('messageType').value = 'invitation';
        const paidCount = document.querySelectorAll('.guest-checkbox:checked[data-fully-paid="1"]').length;
        setReminderAvailable(document.getElementById('whatsappReminderOption'), paidCount < ids.length, document.getElementById('whatsappPaidNote'));
        const bulkNote = document.getElementById('whatsappBulkPaidNote');
        bulkNote.textContent = paidCount + ' of the selected guests ' + (paidCount === 1 ? 'has' : 'have') + ' already paid in full and will be skipped for reminders.';
        bulkNote.classList.toggle('hidden', !paidCount || paidCount === ids.length);
        resetWhatsAppProgress();
        syncTemplateName();

        document.getElementById('whatsappModal').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeWhatsAppModal() {
        const modal = document.getElementById('whatsappModal');
        modal.classList.add('hidden');
        document.body.style.overflow = 'auto';
    }

    function cancelWhatsAppModal() {
        if (sendingMessages) {
            stopMessageSend = true;
            document.getElementById('whatsappCancelBtn').textContent = 'Stopping after current...';
            return;
        }

        closeWhatsAppModal();
    }

    function syncGuestSelection() {
        const checkboxes = Array.from(document.querySelectorAll('.guest-checkbox'));
        const selected = checkboxes.filter(checkbox => checkbox.checked);
        const selectAll = document.getElementById('selectAllGuests');
        const bulkBar = document.getElementById('guestBulkBar');
        const count = document.getElementById('guestSelectedCount');

        if (count) {
            count.textContent = selected.length;
        }

        if (bulkBar) {
            bulkBar.classList.toggle('hidden', selected.length === 0);
        }

        if (selectAll) {
            selectAll.checked = checkboxes.length > 0 && selected.length === checkboxes.length;
            selectAll.indeterminate = selected.length > 0 && selected.length < checkboxes.length;
        }
    }

    function clearGuestSelection() {
        document.querySelectorAll('.guest-checkbox').forEach(checkbox => {
            checkbox.checked = false;
        });
        syncGuestSelection();
    }

    function openPaymentModal(button) {
        const modal = document.getElementById('paymentModal');
        const form = document.getElementById('paymentForm');

        document.getElementById('paymentGuestName').textContent = button.dataset.name;
        document.getElementById('paymentPledged').textContent = button.dataset.pledged;
        document.getElementById('paymentPaid').textContent = button.dataset.paid;
        document.getElementById('paymentBalance').textContent = button.dataset.balance;
        form.action = button.dataset.url;

        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closePaymentModal() {
        document.getElementById('paymentModal').classList.add('hidden');
        document.body.style.overflow = 'auto';
    }

    document.addEventListener('change', function (event) {
        if (event.target.id === 'selectAllGuests') {
            document.querySelectorAll('.guest-checkbox').forEach(checkbox => {
                checkbox.checked = event.target.checked;
            });
            syncGuestSelection();
        } else if (event.target.classList?.contains('guest-checkbox')) {
            syncGuestSelection();
        }
    });

    document.addEventListener('ajax:updated', syncGuestSelection);

    document.getElementById('bulkWhatsAppBtn')?.addEventListener('click', openBulkWhatsAppModal);
    document.getElementById('bulkSmsBtn')?.addEventListener('click', openBulkSmsModal);
    document.getElementById('clearGuestSelection')?.addEventListener('click', clearGuestSelection);

    document.getElementById('whatsappForm')?.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (sendingMessages) return;

        const ids = pendingGuestIds.slice();
        if (!ids.length) return;

        const messageType = document.getElementById('messageType').value;
        const templateName = document.getElementById('templateName').value.trim();
        const templateLanguage = document.getElementById('templateLanguage')?.value || '';
        if (!templateName) {
            document.getElementById('templateName').focus();
            return;
        }

        const submitButton = document.getElementById('whatsappSubmitBtn');
        const originalButtonHtml = submitButton.innerHTML;
        const progress = document.getElementById('whatsappSendProgress');
        const progressText = document.getElementById('whatsappProgressText');
        const progressBar = document.getElementById('whatsappProgressBar');
        let sent = 0;
        let failed = 0;

        sendingMessages = true;
        stopMessageSend = false;
        submitButton.disabled = true;
        submitButton.classList.add('opacity-70', 'cursor-not-allowed');
        submitButton.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Sending...';
        progress.classList.remove('hidden');
        progressBar.style.width = '0%';
        progressText.textContent = '0 of ' + ids.length + ' processed';

        let balanceMessage = null;
        let skipped = 0;

        for (let index = 0; index < ids.length; index++) {
            if (stopMessageSend) break;

            const guestId = ids[index];
            if (messageType === 'reminder' && ids.length > 1
                && document.querySelector('.guest-checkbox[value="' + CSS.escape(guestId) + '"]')?.dataset.fullyPaid === '1') {
                skipped++;
                progressBar.style.width = Math.round(((index + 1) / ids.length) * 100) + '%';
                continue;
            }
            const statusCell = document.getElementById('whatsapp-status-cell-' + guestId);
            const previousStatusHtml = statusCell ? statusCell.innerHTML : '';

            if (statusCell) {
                statusCell.innerHTML = '<span class="text-xs text-surface-400"><i class="fas fa-spinner fa-spin mr-1"></i>Sending...</span>';
            }

            progressText.textContent = 'Sending ' + (index + 1) + ' of ' + ids.length + '...';

            try {
                const response = await fetch(sendMessageUrlBase + '/' + encodeURIComponent(guestId) + '/send-message', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ message_type: messageType, template_name: templateName, template_language: templateLanguage }),
                });

                let data = {};
                try {
                    data = await response.json();
                } catch (error) {
                    data = {};
                }

                if (data.reason === 'insufficient_balance') {
                    if (statusCell) statusCell.innerHTML = previousStatusHtml;
                    balanceMessage = data.message;
                    break;
                }

                if (data.reason === 'already_paid') {
                    if (statusCell) statusCell.innerHTML = previousStatusHtml;
                    skipped++;
                    if (ids.length === 1) balanceMessage = data.message;
                    continue;
                }

                if (statusCell) {
                    statusCell.innerHTML = renderMessageStatus(data.status);
                }

                if (response.ok && data.success) {
                    sent++;
                } else {
                    failed++;
                }
            } catch (error) {
                failed++;
                if (statusCell) {
                    statusCell.innerHTML = '<span class="badge bg-red-100 text-red-700">Failed</span>';
                }
            }

            progressBar.style.width = Math.round(((index + 1) / ids.length) * 100) + '%';
            progressText.textContent = (index + 1) + ' of ' + ids.length + ' processed';

            if (index < ids.length - 1) {
                await new Promise(resolve => setTimeout(resolve, 250));
            }
        }

        const stopped = stopMessageSend;
        sendingMessages = false;
        stopMessageSend = false;
        submitButton.disabled = false;
        submitButton.innerHTML = originalButtonHtml;
        submitButton.classList.remove('opacity-70', 'cursor-not-allowed');
        document.getElementById('whatsappCancelBtn').textContent = 'Cancel';
        closeWhatsAppModal();
        clearGuestSelection();

        let summary = sent + ' message' + (sent === 1 ? '' : 's') + ' accepted' +
            (failed ? ', ' + failed + ' failed' : '') +
            (skipped ? ', ' + skipped + ' skipped (already paid)' : '');
        summary = (stopped ? 'Stopped. ' : '') + summary + '. Refresh later for delivery and RSVP updates.';
        if (balanceMessage) {
            summary = balanceMessage + (sent ? ' ' + sent + ' message' + (sent === 1 ? ' was' : 's were') + ' accepted before it ran out.' : '');
        }
        showGuestToast(summary, failed || balanceMessage ? 'warning' : 'success');
    });

    document.getElementById('smsForm')?.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (sendingSmsMessages) return;

        const guestIds = pendingSmsGuestIds.length ? [...pendingSmsGuestIds] : [document.getElementById('smsGuestId').value].filter(Boolean);
        if (!guestIds.length) return;

        const messageType = document.getElementById('smsMessageType').value;
        const smsTemplateId = document.getElementById('smsTemplateSelect')?.value || null;
        const submitButton = document.getElementById('smsSubmitBtn');
        const cancelButton = document.getElementById('smsCancelBtn');
        const progress = document.getElementById('smsSendProgress');
        const progressBar = document.getElementById('smsProgressBar');
        const progressCount = document.getElementById('smsProgressCount');
        const originalButtonHtml = submitButton.innerHTML;

        sendingSmsMessages = true;
        stopSmsSend = false;
        submitButton.disabled = true;
        submitButton.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Sending...';
        if (guestIds.length > 1) cancelButton.textContent = 'Stop';
        progress.classList.remove('hidden');

        let sent = 0;
        let failed = 0;
        let skipped = 0;
        let balanceMessage = '';
        let lastMessage = '';

        for (let i = 0; i < guestIds.length; i++) {
            if (stopSmsSend) break;

            const guestId = guestIds[i];
            const checkbox = document.querySelector('.guest-checkbox[value="' + guestId + '"]');
            if (messageType === 'reminder' && checkbox?.dataset.fullyPaid === '1') {
                skipped++;
                progressCount.textContent = (i + 1) + ' / ' + guestIds.length;
                progressBar.style.width = Math.round(((i + 1) / guestIds.length) * 100) + '%';
                continue;
            }

            const statusCell = document.getElementById('sms-status-cell-' + guestId);
            if (statusCell) {
                statusCell.innerHTML = '<span class="text-xs text-surface-400"><i class="fas fa-spinner fa-spin mr-1"></i>Sending SMS...</span>';
            }

            try {
                const payload = { channel: 'sms', message_type: messageType };
                if (smsTemplateId) payload.sms_template_id = Number(smsTemplateId);

                const response = await fetch(sendMessageUrlBase + '/' + encodeURIComponent(guestId) + '/send-message', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(payload),
                });

                let data = {};
                try {
                    data = await response.json();
                } catch (error) {
                    data = {};
                }

                lastMessage = data.message || '';

                if (data.reason === 'insufficient_balance') {
                    balanceMessage = data.message || 'SMS balance reached 0.';
                    break;
                }

                if (data.reason === 'already_paid') {
                    skipped++;
                } else {
                    if (statusCell) {
                        statusCell.innerHTML = renderMessageStatus(data.status);
                    }
                    if (data.success) {
                        sent++;
                    } else {
                        failed++;
                    }
                }
            } catch (error) {
                failed++;
                if (statusCell) {
                    statusCell.innerHTML = '<span class="badge bg-red-100 text-red-700">SMS Failed</span>';
                }
            }

            progressCount.textContent = (i + 1) + ' / ' + guestIds.length;
            progressBar.style.width = Math.round(((i + 1) / guestIds.length) * 100) + '%';
        }

        const stopped = stopSmsSend;
        sendingSmsMessages = false;
        stopSmsSend = false;
        submitButton.disabled = false;
        submitButton.innerHTML = originalButtonHtml;
        resetSmsProgress();
        closeSmsModal();

        if (guestIds.length === 1 && !balanceMessage) {
            showGuestToast(lastMessage || (sent ? 'SMS sent.' : 'Failed to send SMS.'), sent ? 'success' : 'warning');
            return;
        }

        clearGuestSelection();
        let summary = sent + ' SMS ' + (sent === 1 ? 'message' : 'messages') + ' sent' +
            (failed ? ', ' + failed + ' failed' : '') +
            (skipped ? ', ' + skipped + ' skipped (already paid)' : '');
        summary = (stopped ? 'Stopped. ' : '') + summary + '.';
        if (balanceMessage) {
            summary = balanceMessage + (sent ? ' ' + sent + ' SMS sent before balance ran out.' : '');
        }
        showGuestToast(summary, failed || balanceMessage ? 'warning' : 'success');
    });

    syncGuestSelection();

    // Close on click outside
    window.onclick = function(event) {
        const whatsappModal = document.getElementById('whatsappModal');
        const smsModal = document.getElementById('smsModal');
        const paymentModal = document.getElementById('paymentModal');

        if (event.target == whatsappModal) {
            cancelWhatsAppModal();
        }

        if (event.target == smsModal) {
            cancelSmsModal();
        }

        if (event.target == paymentModal) {
            closePaymentModal();
        }
    }
</script>
@endsection
