<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\Guest;
use App\Models\SmsMessage;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use App\Services\SwalaSmsService;
use App\Services\WhatsAppService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EventClosingController extends Controller
{
    public function __construct(
        private WhatsAppService $whatsapp,
        private SwalaSmsService $swalaSms,
    ) {}

    public function index(Request $request, Event $event)
    {
        $this->authorizeEvent($event);

        $scope = $request->input('scope', 'invited');
        if (! in_array($scope, ['invited', 'attended', 'eligible'], true)) {
            $scope = 'invited';
        }

        $guests = $this->targetGuests($event, $scope);

        $whatsappStatuses = WhatsAppMessage::where('event_id', $event->id)
            ->where('message_type', 'event_thank_you')
            ->orderBy('id')
            ->get()
            ->keyBy('guest_id');

        $smsStatuses = SmsMessage::where('event_id', $event->id)
            ->where('message_type', 'event_thank_you')
            ->orderBy('id')
            ->get()
            ->keyBy('guest_id');

        $whatsappTemplates = WhatsAppTemplate::orderBy('name')
            ->orderBy('language')
            ->get();

        $defaultTemplate = $whatsappTemplates->first(function (WhatsAppTemplate $t) {
            return str_contains(strtolower($t->name), 'thank')
                || str_contains(strtolower($t->name), 'asante')
                || str_contains(strtolower($t->name), 'shukrani');
        }) ?? $whatsappTemplates->first();

        $guestIds = $guests->pluck('id');
        $whatsappSentCount = $whatsappStatuses
            ->only($guestIds->all())
            ->filter(fn (WhatsAppMessage $m) => in_array($m->status, ['accepted', 'sent', 'delivered', 'read'], true))
            ->count();
        $smsSentCount = $smsStatuses
            ->only($guestIds->all())
            ->filter(fn (SmsMessage $m) => in_array($m->status, ['sent', 'delivered'], true))
            ->count();

        $stats = [
            'total' => $guests->count(),
            'whatsapp_sent' => $whatsappSentCount,
            'sms_sent' => $smsSentCount,
            'thanked' => $guests->filter(function (Guest $guest) use ($whatsappStatuses, $smsStatuses) {
                $wa = $whatsappStatuses->get($guest->id);
                $sms = $smsStatuses->get($guest->id);

                return ($wa && in_array($wa->status, ['accepted', 'sent', 'delivered', 'read'], true))
                    || ($sms && in_array($sms->status, ['sent', 'delivered'], true));
            })->count(),
        ];

        $canSendWhatsApp = $request->user()->canSendOnEvent($event, Event::CHANNEL_WHATSAPP);
        $canSendSms = $request->user()->canSendOnEvent($event, Event::CHANNEL_SMS);
        $canCloseEvent = $request->user()->canOverrideInvitationEligibility($event);

        return view('events.closing', compact(
            'event',
            'guests',
            'scope',
            'whatsappStatuses',
            'smsStatuses',
            'whatsappTemplates',
            'defaultTemplate',
            'stats',
            'canSendWhatsApp',
            'canSendSms',
            'canCloseEvent',
        ));
    }

    public function sendWhatsApp(Request $request, Event $event, Guest $guest)
    {
        $this->authorizeEvent($event);
        abort_unless($guest->event_id === $event->id, 404);
        $this->authorizeEventChannel($event, Event::CHANNEL_WHATSAPP);

        $validated = $request->validate([
            'template_name' => 'required|string|max:255',
            'template_language' => 'nullable|string|max:50',
        ]);

        [$templateName, $templateLanguage] = $this->resolveTemplate(
            $validated['template_name'],
            $validated['template_language'] ?? null
        );

        $guest->loadMissing(['event', 'invitation']);
        $sent = $this->whatsapp->sendEventThankYou($guest, $guest->invitation, $templateName, $templateLanguage);

        $latest = WhatsAppMessage::where('event_id', $event->id)
            ->where('guest_id', $guest->id)
            ->where('message_type', 'event_thank_you')
            ->latest('id')
            ->first();

        if ($sent) {
            ActivityLog::create([
                'event_id' => $event->id,
                'user_id' => Auth::id(),
                'action' => 'event_thank_you_sent',
                'description' => "Sent post-event WhatsApp thank-you ({$templateName} / {$templateLanguage}) to {$guest->full_name}.",
            ]);
        }

        $message = $sent
            ? "WhatsApp thank-you sent to {$guest->full_name}."
            : ($latest?->failure_reason ?: "Failed to send WhatsApp thank-you to {$guest->full_name}.");

        if ($request->wantsJson()) {
            return response()->json([
                'success' => $sent,
                'message' => $message,
                'status' => $latest?->simple_status_label ?? ($sent ? 'Sent' : 'Failed'),
                'failure_reason' => $latest?->failure_reason,
                'badge_class' => $latest?->simple_status_badge_class ?? ($sent ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'),
                'whatsapp_balance' => $event->fresh()->whatsapp_balance,
            ], $sent ? 200 : 422);
        }

        return back()->with($sent ? 'success' : 'error', $message);
    }

    public function sendSms(Request $request, Event $event, Guest $guest)
    {
        $this->authorizeEvent($event);
        abort_unless($guest->event_id === $event->id, 404);
        $this->authorizeEventChannel($event, Event::CHANNEL_SMS);

        $guest->loadMissing('invitation');
        $sms = $this->swalaSms->send($guest, $event, 'event_thank_you', $guest->invitation);
        $sent = $sms->status === 'sent';

        if ($sent) {
            ActivityLog::create([
                'event_id' => $event->id,
                'user_id' => Auth::id(),
                'action' => 'event_thank_you_sms_sent',
                'description' => "Sent post-event thank-you SMS to {$guest->full_name}.",
            ]);
        }

        $message = $sent
            ? "Thank-you SMS sent to {$guest->full_name}."
            : ($sms->failure_reason ?: "Failed to send thank-you SMS to {$guest->full_name}.");

        if ($request->wantsJson()) {
            return response()->json([
                'success' => $sent,
                'message' => $message,
                'status' => $sms->simple_status_label,
                'failure_reason' => $sms->failure_reason,
                'badge_class' => $sms->simple_status_badge_class,
                'sms_balance' => $event->fresh()->sms_balance,
            ], $sent ? 200 : 422);
        }

        return back()->with($sent ? 'success' : 'error', $message);
    }

    public function sendAll(Request $request, Event $event)
    {
        $this->authorizeEvent($event);

        $validated = $request->validate([
            'channel' => 'required|in:whatsapp,sms',
            'scope' => 'nullable|in:invited,attended,eligible',
            'template_name' => 'required_if:channel,whatsapp|nullable|string|max:255',
            'template_language' => 'nullable|string|max:50',
        ]);

        $channel = $validated['channel'];
        $scope = $validated['scope'] ?? 'invited';

        $this->authorizeEventChannel(
            $event,
            $channel === 'whatsapp' ? Event::CHANNEL_WHATSAPP : Event::CHANNEL_SMS
        );

        $guests = $this->targetGuests($event, $scope);

        $sent = 0;
        $skipped = 0;
        $failed = 0;

        if ($channel === 'whatsapp') {
            [$templateName, $templateLanguage] = $this->resolveTemplate(
                (string) $validated['template_name'],
                $validated['template_language'] ?? null
            );

            $alreadySentIds = WhatsAppMessage::where('event_id', $event->id)
                ->where('message_type', 'event_thank_you')
                ->whereIn('status', ['accepted', 'sent', 'delivered', 'read'])
                ->pluck('guest_id')
                ->flip();

            foreach ($guests as $guest) {
                if ($alreadySentIds->has($guest->id)) {
                    $skipped++;

                    continue;
                }

                $guest->setRelation('event', $event);
                $ok = $this->whatsapp->sendEventThankYou($guest, $guest->invitation, $templateName, $templateLanguage);
                $ok ? $sent++ : $failed++;
            }
        } else {
            $alreadySentIds = SmsMessage::where('event_id', $event->id)
                ->where('message_type', 'event_thank_you')
                ->whereIn('status', ['sent', 'delivered'])
                ->pluck('guest_id')
                ->flip();

            foreach ($guests as $guest) {
                if ($alreadySentIds->has($guest->id)) {
                    $skipped++;

                    continue;
                }

                $sms = $this->swalaSms->send($guest, $event, 'event_thank_you', $guest->invitation);
                $sms->status === 'sent' ? $sent++ : $failed++;
            }
        }

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => Auth::id(),
            'action' => 'event_thank_you_bulk_sent',
            'description' => "Bulk post-event thank-you ({$channel}): {$sent} sent, {$skipped} already sent, {$failed} failed.",
        ]);

        $summary = "Thank-you ({$channel}): {$sent} sent";
        if ($skipped > 0) {
            $summary .= ", {$skipped} already thanked";
        }
        if ($failed > 0) {
            $summary .= ", {$failed} failed";
        }
        $summary .= '.';

        if ($request->wantsJson()) {
            return response()->json([
                'success' => $failed === 0 || $sent > 0,
                'message' => $summary,
                'sent' => $sent,
                'skipped' => $skipped,
                'failed' => $failed,
            ]);
        }

        return back()->with($failed > 0 && $sent === 0 ? 'error' : 'success', $summary);
    }

    public function close(Request $request, Event $event)
    {
        $this->authorizeEvent($event);
        abort_unless(
            $request->user()->canOverrideInvitationEligibility($event),
            403,
            'Only an administrator or the event owner can close this event.'
        );

        $event->update(['status' => 'completed']);

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => Auth::id(),
            'action' => 'event_closed',
            'description' => "Event '{$event->name}' was closed and marked as completed.",
        ]);

        return redirect()
            ->route('events.closing.index', $event)
            ->with('success', "Event '{$event->name}' has been closed and marked as completed.");
    }

    public function reopen(Request $request, Event $event)
    {
        $this->authorizeEvent($event);
        abort_unless(
            $request->user()->canOverrideInvitationEligibility($event),
            403,
            'Only an administrator or the event owner can reopen this event.'
        );

        $event->update(['status' => 'active']);

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => Auth::id(),
            'action' => 'event_reopened',
            'description' => "Event '{$event->name}' was reopened and marked as active.",
        ]);

        return redirect()
            ->route('events.closing.index', $event)
            ->with('success', "Event '{$event->name}' has been reopened.");
    }

    /** @return Collection<int, Guest> */
    private function targetGuests(Event $event, string $scope): Collection
    {
        $query = $event->guests()->with('invitation')->orderBy('full_name')->orderBy('id');

        if ($scope === 'attended') {
            $query->whereHas('invitation', fn ($q) => $q->where('attendance_status', 'attended'));
        } elseif ($scope === 'eligible') {
            $event->applyInvitationEligibilityFilter($query);
        } else {
            $query->where(function ($invited) {
                $invited->whereHas('invitation', function ($q) {
                    $q->whereIn('send_status', ['sent', 'delivered', 'read'])
                        ->orWhere('attendance_status', 'attended');
                })->orWhereHas('smsMessages', function ($q) {
                    $q->where('message_type', 'invitation')
                        ->whereIn('status', ['sent', 'delivered']);
                });
            });
        }

        return $query->get();
    }

    /** @return array{0: string, 1: string} */
    private function resolveTemplate(string $templateName, ?string $templateLanguage): array
    {
        $template = $templateLanguage
            ? WhatsAppTemplate::where('name', $templateName)->where('language', $templateLanguage)->first()
            : WhatsAppTemplate::where('name', $templateName)->first();

        if ($template) {
            return [$template->name, $template->language];
        }

        return [$templateName, $templateLanguage ?: 'sw'];
    }

    private function authorizeEventChannel(Event $event, string $channel): void
    {
        abort_unless(
            Auth::user()->canSendOnEvent($event, $channel),
            403,
            'You do not have permission to send messages on this channel for this event.'
        );
    }
}
