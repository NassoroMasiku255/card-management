@extends('layouts.app')

@section('title', 'Close Event & Thank Guests - ' . $event->name)

@section('content')
@php
    $statusTone = match ($event->status) {
        'active' => 'bg-green-100 text-green-700',
        'completed' => 'bg-blue-100 text-blue-700',
        'cancelled' => 'bg-red-100 text-red-700',
        default => 'bg-surface-100 text-surface-600',
    };
@endphp

<!-- Breadcrumb -->
<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
    <a href="{{ route('events.show', $event) }}" class="text-sm font-medium text-surface-500 transition hover:text-surface-800">
        <i class="fas fa-arrow-left mr-1.5"></i> Back to {{ $event->name }}
    </a>
    <div class="flex items-center gap-2 text-xs text-surface-400">
        <span class="max-w-[160px] truncate">{{ $event->name }}</span>
        <i class="fas fa-chevron-right text-[8px]"></i>
        <span class="font-medium text-surface-600">Close Event</span>
    </div>
</div>

<!-- Header -->
<div class="card-surface mb-6 overflow-hidden border-l-4 border-primary-500">
    <div class="flex flex-col gap-5 p-5 sm:p-6 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="badge {{ $statusTone }}">{{ $event->status === 'completed' ? 'Closed (Completed)' : ucfirst($event->status) }}</span>
                <span class="badge bg-surface-100 text-surface-600">{{ $event->event_date->format('d M Y') }}</span>
            </div>
            <h1 class="mt-2 font-display text-2xl font-bold leading-tight text-surface-900 sm:text-3xl">Close Event &amp; Thank Guests</h1>
            <p class="mt-1.5 text-sm text-surface-500">
                Send a post-event thank-you message via WhatsApp or Swala SMS to invited guests (one by one or all at once), then close the event.
            </p>
        </div>

        @if($canCloseEvent)
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            @if($event->status === 'completed')
            <form method="POST" action="{{ route('events.reopen', $event) }}"
                data-confirm="Reopen this event and mark it as active again?"
                data-confirm-title="Reopen Event"
                data-confirm-button="Reopen Event"
                data-confirm-variant="primary">
                @csrf
                <button type="submit" class="btn btn-outline">
                    <i class="fas fa-rotate-left"></i> Reopen Event
                </button>
            </form>
            @else
            <form method="POST" action="{{ route('events.close', $event) }}"
                data-confirm="Close this event and mark it as completed? ({{ $stats['thanked'] }} of {{ $stats['total'] }} guests thanked so far)"
                data-confirm-title="Close Event"
                data-confirm-button="Close Event"
                data-confirm-variant="warning">
                @csrf
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-flag-checkered"></i> Close Event
                </button>
            </form>
            @endif
        </div>
        @endif
    </div>

    @include('events.partials.section-nav', ['active' => 'closing'])
</div>

<!-- Stats -->
<div class="mb-6 grid grid-cols-2 gap-px overflow-hidden rounded-2xl border border-surface-200 bg-surface-200 shadow-soft lg:grid-cols-4">
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Target Guests</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-surface-900">{{ number_format($stats['total']) }}</p>
        <p class="mt-1 text-xs text-surface-400">{{ $scope === 'invited' ? 'Invited to attend' : ($scope === 'attended' ? 'Checked in' : 'All eligible') }}</p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">Thanked (Any Channel)</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-emerald-600">{{ number_format($stats['thanked']) }}</p>
        <p class="mt-1 text-xs text-surface-400">of {{ number_format($stats['total']) }} guests</p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">WhatsApp Thank-You</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-green-600">{{ number_format($stats['whatsapp_sent']) }}</p>
        <p class="mt-1 text-xs text-surface-400">Balance: <span id="closingWaBalance">{{ number_format($event->whatsapp_balance) }}</span></p>
    </div>
    <div class="bg-white p-4 sm:p-5">
        <p class="text-xs font-medium text-surface-500">SMS Thank-You</p>
        <p class="mt-1.5 text-2xl font-semibold tracking-tight text-blue-600">{{ number_format($stats['sms_sent']) }}</p>
        <p class="mt-1 text-xs text-surface-400">Balance: <span id="closingSmsBalance">{{ number_format($event->sms_balance) }}</span></p>
    </div>
</div>

<!-- Step 1: Template Selection & Bulk Send -->
<div class="card-surface mb-6 overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-100 px-5 py-4">
        <div>
            <h2 class="text-sm font-semibold text-surface-900">Step 1: Send Post-Event Thank-You Message</h2>
            <p class="mt-0.5 text-xs text-surface-500">Choose your WhatsApp template (from the synced template list) or send via Swala SMS — one by one or to all guests at once.</p>
        </div>
        <div class="flex items-center gap-1 rounded-xl bg-surface-100 p-1 text-xs">
            <a href="{{ route('events.closing.index', [$event, 'scope' => 'invited']) }}"
                class="rounded-lg px-3 py-1.5 font-medium transition {{ $scope === 'invited' ? 'bg-white text-surface-900 shadow-xs' : 'text-surface-500 hover:text-surface-800' }}">
                Invited Guests
            </a>
            <a href="{{ route('events.closing.index', [$event, 'scope' => 'attended']) }}"
                class="rounded-lg px-3 py-1.5 font-medium transition {{ $scope === 'attended' ? 'bg-white text-surface-900 shadow-xs' : 'text-surface-500 hover:text-surface-800' }}">
                Attended Only
            </a>
            <a href="{{ route('events.closing.index', [$event, 'scope' => 'eligible']) }}"
                class="rounded-lg px-3 py-1.5 font-medium transition {{ $scope === 'eligible' ? 'bg-white text-surface-900 shadow-xs' : 'text-surface-500 hover:text-surface-800' }}">
                All Eligible
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-5 p-5 lg:grid-cols-12">
        <!-- Controls -->
        <div class="space-y-4 lg:col-span-7">
            @if($canSendWhatsApp)
            <div>
                <label for="closingTemplateSelect" class="label-field">WhatsApp Thank-You Template (Name &amp; Language)</label>
                @if($whatsappTemplates->isNotEmpty())
                <select id="closingTemplateSelect" class="input-field" onchange="syncClosingTemplateSelection()">
                    @foreach($whatsappTemplates as $tpl)
                    <option value="{{ $tpl->name }}"
                        data-language="{{ $tpl->language }}"
                        {{ $defaultTemplate && $defaultTemplate->id === $tpl->id ? 'selected' : '' }}>
                        {{ $tpl->name }} ({{ $tpl->language }})@if($tpl->status !== 'APPROVED') — {{ $tpl->status }}@endif
                    </option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-surface-400">
                    Parameters sent automatically: <code class="text-surface-600">@{{1}}</code> = Guest full name, <code class="text-surface-600">@{{2}}</code> = {{ $event->name }}.
                </p>
                @else
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800">
                    No WhatsApp templates synced yet. An administrator can sync templates under <strong>WhatsApp Templates</strong>.
                </div>
                @endif
            </div>
            @endif

            <div class="flex flex-wrap items-center gap-2.5 pt-1">
                @if($canSendWhatsApp && $whatsappTemplates->isNotEmpty())
                <form method="POST" action="{{ route('events.closing.thank-you.send-all', $event) }}" id="sendAllWhatsAppForm"
                    data-confirm="Send WhatsApp thank-you message to all unsent guests in this list?"
                    data-confirm-title="Send WhatsApp Thank-You to All"
                    data-confirm-button="Send All"
                    data-confirm-variant="primary"
                    data-loading-text="Sending WhatsApp thank-you messages..." data-loading-hint="Sending to all unsent invited guests.">
                    @csrf
                    <input type="hidden" name="channel" value="whatsapp">
                    <input type="hidden" name="scope" value="{{ $scope }}">
                    <input type="hidden" name="template_name" id="bulkWaTemplateName" value="{{ $defaultTemplate?->name }}">
                    <input type="hidden" name="template_language" id="bulkWaTemplateLanguage" value="{{ $defaultTemplate?->language }}">
                    <button type="submit" class="btn btn-primary" {{ $guests->isEmpty() ? 'disabled' : '' }}>
                        <i class="fab fa-whatsapp"></i> Send Thank-You to All (WhatsApp)
                    </button>
                </form>
                @endif

                @if($canSendSms)
                <form method="POST" action="{{ route('events.closing.thank-you.send-all', $event) }}"
                    data-confirm="Send Swala SMS thank-you message to all unsent guests in this list?"
                    data-confirm-title="Send SMS Thank-You to All"
                    data-confirm-button="Send All"
                    data-confirm-variant="primary"
                    data-loading-text="Sending SMS thank-you messages..." data-loading-hint="Sending via Swala SMS to all unsent invited guests.">
                    @csrf
                    <input type="hidden" name="channel" value="sms">
                    <input type="hidden" name="scope" value="{{ $scope }}">
                    <button type="submit" class="btn btn-outline" {{ $guests->isEmpty() ? 'disabled' : '' }}>
                        <i class="fas fa-sms"></i> Send Thank-You to All (SMS)
                    </button>
                </form>
                @endif

                @if(! $canSendWhatsApp && ! $canSendSms)
                <p class="text-xs text-surface-400">You do not have WhatsApp or SMS sending permissions on this event.</p>
                @endif
            </div>
        </div>

        <!-- Message preview -->
        <div class="lg:col-span-5">
            <div class="rounded-xl border border-surface-200 bg-surface-50 p-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-surface-500 mb-2">Message Preview</p>
                <div class="whitespace-pre-line text-xs leading-relaxed text-surface-700">🎉 *ASANTE KWA KUWA SEHEMU YA TUKIO LETU MAALUM!* ❤️

Mpendwa *[Guest Name]*,

Kwa niaba ya timu ya *{{ $event->name }}*, tunapenda kukushukuru kwa dhati kwa kuwa sehemu ya tukio hili maalum. 🙏

Uwepo wako, msaada, na ushiriki wako umefanya tukio hili kuwa la kukumbukwa, na tunakuthamini sana.

✨ Tunatumaini ulifurahia na kujenga kumbukumbu nzuri.

Iwapo wewe, familia yako, au marafiki zako mtahitaji huduma zetu siku zijazo, tutafurahi kuwasaidia.

📞 *Wasiliana Nasi:*
+255750960863
+255679038385</div>
                <p class="mt-2.5 text-[11px] text-surface-400">SMS automatically uses plain GSM text via Swala SMS ({{ config('services.swalasms.sender_id') ?: 'Hamasika' }}).</p>
            </div>
        </div>
    </div>
</div>

<!-- Guest List (One-by-one sending) -->
<div class="card-surface mb-6 overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-100 px-5 py-3.5">
        <div>
            <h2 class="text-sm font-semibold text-surface-900">Invited Guests ({{ $guests->count() }})</h2>
            <p class="mt-0.5 text-xs text-surface-500">Send thank-you messages individually or check delivery status per guest.</p>
        </div>
    </div>

    @if($guests->isEmpty())
    <div class="p-10 text-center">
        <p class="text-sm font-medium text-surface-700">No guests found in this filter.</p>
        <p class="mt-1 text-xs text-surface-400">Try switching to <strong>All Eligible</strong> if invitations were distributed manually outside WhatsApp/SMS.</p>
    </div>
    @else
    <div class="overflow-x-auto responsive-table-wrap">
        <table class="w-full responsive-table">
            <thead class="bg-surface-50 border-b border-surface-100">
                <tr>
                    <th class="px-5 py-2.5 text-left text-xs font-medium text-surface-500">Guest</th>
                    <th class="px-3 py-2.5 text-left text-xs font-medium text-surface-500">Phone</th>
                    <th class="px-3 py-2.5 text-left text-xs font-medium text-surface-500">Attendance</th>
                    <th class="px-3 py-2.5 text-left text-xs font-medium text-surface-500">WhatsApp Thank-You</th>
                    <th class="px-3 py-2.5 text-left text-xs font-medium text-surface-500">SMS Thank-You</th>
                    <th class="px-5 py-2.5 text-right text-xs font-medium text-surface-500">Send One by One</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-surface-100">
                @foreach($guests as $guest)
                @php
                    $waMsg = $whatsappStatuses->get($guest->id);
                    $smsMsg = $smsStatuses->get($guest->id);
                @endphp
                <tr class="transition hover:bg-surface-50" id="closing-guest-row-{{ $guest->id }}">
                    <td class="px-5 py-3" data-label="Guest">
                        <div class="text-sm font-medium text-surface-900">{{ $guest->full_name }}</div>
                        <div class="text-[11px] font-mono text-surface-400">{{ $guest->unique_id }}</div>
                    </td>
                    <td class="px-3 py-3 text-sm text-surface-600" data-label="Phone">
                        {{ $guest->phone_number ?: '—' }}
                    </td>
                    <td class="px-3 py-3" data-label="Attendance">
                        @if($guest->invitation?->attendance_status === 'attended')
                        <span class="badge bg-green-100 text-green-700">Attended</span>
                        @else
                        <span class="badge bg-surface-100 text-surface-600">Invited</span>
                        @endif
                    </td>
                    <td class="px-3 py-3" id="closing-wa-status-{{ $guest->id }}" data-label="WhatsApp Thank-You">
                        @if($waMsg)
                        <span class="badge {{ $waMsg->simple_status_badge_class }}">{{ $waMsg->simple_status_label }}</span>
                        @else
                        <span class="badge bg-surface-100 text-surface-500">Not sent</span>
                        @endif
                    </td>
                    <td class="px-3 py-3" id="closing-sms-status-{{ $guest->id }}" data-label="SMS Thank-You">
                        @if($smsMsg)
                        <span class="badge {{ $smsMsg->simple_status_badge_class }}">{{ $smsMsg->simple_status_label }}</span>
                        @else
                        <span class="badge bg-surface-100 text-surface-500">Not sent</span>
                        @endif
                    </td>
                    <td class="px-5 py-3 text-right" data-label="Actions">
                        <div class="inline-flex items-center gap-1.5">
                            @if($canSendWhatsApp && $whatsappTemplates->isNotEmpty())
                            <button type="button"
                                onclick="sendSingleThankYouWhatsApp({{ $guest->id }}, @js(route('events.closing.thank-you.whatsapp', [$event, $guest])), this)"
                                class="btn btn-sm bg-green-50 text-green-700 hover:bg-green-100 border border-green-200">
                                <i class="fab fa-whatsapp"></i> WhatsApp
                            </button>
                            @endif
                            @if($canSendSms)
                            <button type="button"
                                onclick="sendSingleThankYouSms({{ $guest->id }}, @js(route('events.closing.thank-you.sms', [$event, $guest])), this)"
                                class="btn btn-sm bg-blue-50 text-blue-700 hover:bg-blue-100 border border-blue-200">
                                <i class="fas fa-sms"></i> SMS
                            </button>
                            @endif
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>

<!-- Step 2: Close Event -->
@if($canCloseEvent)
<div class="card-surface overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-4 p-5 sm:p-6">
        <div class="min-w-0">
            <h2 class="text-sm font-semibold text-surface-900">Step 2: Close Event</h2>
            @if($event->status === 'completed')
            <p class="mt-1 text-xs text-surface-500">
                This event is currently marked as <strong>Completed (Closed)</strong>. You can still send remaining thank-you messages or reopen the event anytime.
            </p>
            @else
            <p class="mt-1 text-xs text-surface-500">
                Once you've finished thanking your invited guests ({{ $stats['thanked'] }} of {{ $stats['total'] }} thanked), close the event to mark it as <strong>Completed</strong>.
            </p>
            @endif
        </div>
        <div class="shrink-0">
            @if($event->status === 'completed')
            <form method="POST" action="{{ route('events.reopen', $event) }}"
                data-confirm="Reopen this event and mark it as active?"
                data-confirm-title="Reopen Event"
                data-confirm-button="Reopen Event"
                data-confirm-variant="primary">
                @csrf
                <button type="submit" class="btn btn-outline">
                    <i class="fas fa-rotate-left"></i> Reopen Event
                </button>
            </form>
            @else
            <form method="POST" action="{{ route('events.close', $event) }}"
                data-confirm="Are you sure you want to close {{ $event->name }} and mark it as completed?"
                data-confirm-title="Close Event"
                data-confirm-button="Close Event"
                data-confirm-variant="warning">
                @csrf
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-flag-checkered"></i> Close Event (Mark Completed)
                </button>
            </form>
            @endif
        </div>
    </div>
</div>
@endif

<script>
function getSelectedClosingTemplate() {
    const select = document.getElementById('closingTemplateSelect');
    if (!select) return { name: '', language: '' };
    const option = select.options[select.selectedIndex];
    return {
        name: select.value || '',
        language: option?.dataset?.language || ''
    };
}

function syncClosingTemplateSelection() {
    const tpl = getSelectedClosingTemplate();
    const nameInput = document.getElementById('bulkWaTemplateName');
    const langInput = document.getElementById('bulkWaTemplateLanguage');
    if (nameInput) nameInput.value = tpl.name;
    if (langInput) langInput.value = tpl.language;
}

async function sendSingleThankYouWhatsApp(guestId, url, button) {
    const tpl = getSelectedClosingTemplate();
    if (!tpl.name) {
        await window.appAlert({ title: 'Template Required', message: 'Please select a WhatsApp template first.', variant: 'warning' });
        return;
    }

    const ok = await window.appConfirm({
        title: 'Send WhatsApp Thank-You',
        message: 'Send WhatsApp thank-you message to this guest using "' + tpl.name + '"?',
        confirmText: 'Send',
        variant: 'primary',
    });
    if (!ok) {
        return;
    }

    const originalHtml = button.innerHTML;
    button.disabled = true;
    button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';

    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
            },
            body: JSON.stringify({
                template_name: tpl.name,
                template_language: tpl.language
            })
        });
        const data = await response.json();
        const cell = document.getElementById('closing-wa-status-' + guestId);
        if (cell && data.status) {
            cell.innerHTML = '<span class="badge ' + (data.badge_class || 'bg-surface-100 text-surface-600') + '">' + data.status + '</span>';
        }
        if (typeof data.whatsapp_balance !== 'undefined') {
            const bal = document.getElementById('closingWaBalance');
            if (bal) bal.textContent = Number(data.whatsapp_balance).toLocaleString();
        }
        if (!response.ok || !data.success) {
            await window.appAlert({ title: 'WhatsApp Send Failed', message: data.message || 'Failed to send WhatsApp thank-you.', variant: 'danger' });
        }
    } catch (e) {
        await window.appAlert({ title: 'Network Error', message: 'Network error while sending WhatsApp thank-you.', variant: 'danger' });
    } finally {
        button.disabled = false;
        button.innerHTML = originalHtml;
    }
}

async function sendSingleThankYouSms(guestId, url, button) {
    const ok = await window.appConfirm({
        title: 'Send SMS Thank-You',
        message: 'Send Swala SMS thank-you message to this guest?',
        confirmText: 'Send SMS',
        variant: 'primary',
    });
    if (!ok) {
        return;
    }

    const originalHtml = button.innerHTML;
    button.disabled = true;
    button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';

    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
            },
            body: JSON.stringify({})
        });
        const data = await response.json();
        const cell = document.getElementById('closing-sms-status-' + guestId);
        if (cell && data.status) {
            cell.innerHTML = '<span class="badge ' + (data.badge_class || 'bg-surface-100 text-surface-600') + '">' + data.status + '</span>';
        }
        if (typeof data.sms_balance !== 'undefined') {
            const bal = document.getElementById('closingSmsBalance');
            if (bal) bal.textContent = Number(data.sms_balance).toLocaleString();
        }
        if (!response.ok || !data.success) {
            await window.appAlert({ title: 'SMS Send Failed', message: data.message || 'Failed to send SMS thank-you.', variant: 'danger' });
        }
    } catch (e) {
        await window.appAlert({ title: 'Network Error', message: 'Network error while sending SMS thank-you.', variant: 'danger' });
    } finally {
        button.disabled = false;
        button.innerHTML = originalHtml;
    }
}
</script>
@endsection
