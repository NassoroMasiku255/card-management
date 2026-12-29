<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Invitation;
use App\Models\SmsTemplate;
use App\Models\WhatsAppTemplate;
use App\Services\CardStamper;
use App\Services\SwalaSmsService;
use App\Services\WhatsAppService;
use App\Support\Uploads;
use Illuminate\Http\Request;

class MobileInvitationController extends Controller
{
    public function index(Request $request, Event $event)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);

        $search = trim((string) $request->query('search', ''));
        $sendStatus = (string) $request->query('send_status', 'all');

        $invitations = $event->invitations()
            ->with(['guest', 'latestWhatsAppMessage', 'latestSmsMessage'])
            ->get()
            ->filter(fn (Invitation $inv) => $inv->guest !== null)
            ->sortBy(fn (Invitation $inv) => mb_strtolower($inv->guest->full_name))
            ->values();

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $invitations = $invitations->filter(fn (Invitation $inv) => str_contains(mb_strtolower($inv->guest->full_name), $needle)
                || str_contains(mb_strtolower((string) $inv->guest->phone_number), $needle)
                || str_contains(mb_strtolower((string) $inv->guest->unique_id), $needle))->values();
        }

        if ($sendStatus !== 'all') {
            $invitations = $invitations->filter(fn (Invitation $inv) => $inv->send_status === $sendStatus)->values();
        }

        return response()->json([
            'card_template_url' => $event->card_template_url,
            'stamp_guest_name' => (bool) $event->stamp_guest_name,
            'can_send_whatsapp' => $user->canSendOnEvent($event, Event::CHANNEL_WHATSAPP),
            'can_send_sms' => $user->canSendOnEvent($event, Event::CHANNEL_SMS),
            'whatsapp_balance' => (int) $event->whatsapp_balance,
            'sms_balance' => (int) $event->sms_balance,
            'whatsapp_templates' => WhatsAppTemplate::approved()->orderBy('name')->get(['id', 'name', 'language', 'body_text']),
            'sms_templates' => SmsTemplate::where('is_active', true)->orderByDesc('is_default')->orderBy('label')->get(['id', 'name', 'label', 'message_type', 'body']),
            'invitations' => $invitations->map(fn (Invitation $inv) => $this->invitationPayload($event, $inv))->values(),
        ]);
    }

    public function updateCardTemplate(Request $request, Event $event)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);

        $validated = $request->validate([
            'card_template' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:500',
            'stamp_guest_name' => 'nullable|boolean',
        ]);

        if ($request->hasFile('card_template')) {
            if ($event->card_template_path) {
                Uploads::delete($event->card_template_path);
            }
            $event->card_template_path = Uploads::store($request->file('card_template'), "events/card-templates/{$event->id}");
        }

        if (array_key_exists('stamp_guest_name', $validated)) {
            $event->stamp_guest_name = (bool) $validated['stamp_guest_name'];
        }

        $event->save();
        $result = app(CardStamper::class)->propagateEventTemplates($event->fresh(), true, true);
        $count = (int) ($result['stamped'] ?? 0);

        return response()->json([
            'message' => "Card template saved and propagated to {$count} eligible guest(s).",
            'card_template_url' => $event->fresh()->card_template_url,
            'stamp_guest_name' => (bool) $event->stamp_guest_name,
            'propagated_count' => $count,
        ]);
    }

    public function uploadCard(Request $request, Event $event, Invitation $invitation, CardStamper $stamper)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);
        abort_unless($invitation->event_id === $event->id, 404);

        $request->validate([
            'card_image' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'stamp_guest_name' => 'nullable|boolean',
        ]);

        $path = Uploads::store($request->file('card_image'), "invitation-cards/{$event->id}");
        $stampName = $request->has('stamp_guest_name')
            ? $request->boolean('stamp_guest_name')
            : (bool) $event->stamp_guest_name;

        $invitation->update([
            'card_source_path' => $path,
            'card_image_path' => $path,
            'is_custom_card' => true,
            'card_stamped_with_name' => $stampName,
        ]);

        $stamper->stamp($invitation->fresh(['event', 'guest']));

        return response()->json([
            'message' => 'Custom card uploaded and stamped.',
            'invitation' => $this->invitationPayload($event, $invitation->fresh('guest')),
        ]);
    }

    public function updateCardType(Request $request, Event $event, Invitation $invitation, CardStamper $stamper)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);
        abort_unless($invitation->event_id === $event->id, 404);

        $validated = $request->validate([
            'card_type' => 'nullable|in:single,double,auto',
        ]);

        $override = ($validated['card_type'] ?? 'auto') === 'auto' ? null : $validated['card_type'];
        $invitation->update(['card_type_override' => $override]);

        if ($invitation->card_source_path) {
            $stamper->stamp($invitation->fresh(['event', 'guest']));
        }

        return response()->json([
            'message' => 'Card type updated.',
            'invitation' => $this->invitationPayload($event, $invitation->fresh('guest')),
        ]);
    }

    public function send(Request $request, Event $event, Invitation $invitation, WhatsAppService $whatsApp)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);
        abort_unless($user->canSendOnEvent($event, Event::CHANNEL_WHATSAPP), 403, 'You do not have WhatsApp sending permission for this event.');
        abort_unless($invitation->event_id === $event->id, 404);

        if (! $event->hasMessageBalance(Event::CHANNEL_WHATSAPP)) {
            return response()->json(['message' => 'No WhatsApp message balance remaining for this event.'], 422);
        }

        $validated = $request->validate([
            'template_name' => 'nullable|string|max:120',
            'template_language' => 'nullable|string|max:20',
        ]);

        $ok = $whatsApp->sendInvitation(
            $invitation->load('guest', 'event'),
            $validated['template_name'] ?? null,
            $validated['template_language'] ?? null
        );

        return response()->json([
            'success' => $ok,
            'message' => $ok ? 'WhatsApp invitation sent.' : 'Failed to send WhatsApp invitation.',
            'whatsapp_balance' => (int) $event->fresh()->whatsapp_balance,
            'invitation' => $this->invitationPayload($event, $invitation->fresh('guest')),
        ], $ok ? 200 : 422);
    }

    public function sendSms(Request $request, Event $event, Invitation $invitation, SwalaSmsService $sms)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);
        abort_unless($user->canSendOnEvent($event, Event::CHANNEL_SMS), 403, 'You do not have SMS sending permission for this event.');
        abort_unless($invitation->event_id === $event->id, 404);

        if (! $event->hasMessageBalance(Event::CHANNEL_SMS)) {
            return response()->json(['message' => 'No SMS balance remaining for this event.'], 422);
        }

        $validated = $request->validate([
            'sms_template_id' => 'nullable|integer|exists:sms_templates,id',
        ]);

        $smsTemplate = ! empty($validated['sms_template_id'])
            ? SmsTemplate::where('is_active', true)->find($validated['sms_template_id'])
            : null;

        $msg = $sms->send($invitation->guest, $event, 'invitation', $invitation, $smsTemplate);
        $ok = in_array($msg->status, ['sent', 'delivered'], true);

        return response()->json([
            'success' => $ok,
            'message' => $ok ? 'Normal SMS invitation sent.' : ($msg->error_message ?: 'Failed to send SMS invitation.'),
            'sms_balance' => (int) $event->fresh()->sms_balance,
        ], $ok ? 200 : 422);
    }

    private function invitationPayload(Event $event, Invitation $invitation): array
    {
        $guest = $invitation->guest;
        $invitation->setRelation('event', $event);

        return [
            'id' => $invitation->id,
            'guest_id' => $guest->id,
            'guest_name' => $guest->full_name,
            'unique_id' => $guest->unique_id,
            'phone_number' => $guest->phone_number,
            'card_type' => $invitation->cardType(),
            'card_type_override' => $invitation->card_type_override,
            'card_image_url' => $invitation->card_image_url,
            'public_url' => route('invitation.public', $invitation->qr_code_data),
            'send_status' => $invitation->send_status,
            'sent_at' => $invitation->sent_at?->toIso8601String(),
            'rsvp_status' => $invitation->rsvp_status,
            'rsvp_responded_at' => $invitation->rsvp_responded_at?->toIso8601String(),
            'latest_whatsapp_status' => $invitation->latestWhatsAppMessage?->status,
            'latest_sms_status' => $invitation->latestSmsMessage?->status,
            'whatsapp_sent' => $invitation->latestWhatsAppMessage !== null,
            'sms_sent' => $invitation->latestSmsMessage !== null,
            'sent_channel' => (function () use ($invitation): ?string {
                $whatsapp = $invitation->latestWhatsAppMessage;
                $sms = $invitation->latestSmsMessage;
                if ($whatsapp === null && $sms === null) return null;
                if ($sms === null) return 'whatsapp';
                if ($whatsapp === null) return 'sms';

                $smsTime = $sms->sent_at ?? $sms->created_at;
                $whatsappTime = $whatsapp->sent_at ?? $whatsapp->created_at;
                return $smsTime !== null
                    && $whatsappTime !== null
                    && $smsTime->greaterThanOrEqualTo($whatsappTime)
                    ? 'sms'
                    : 'whatsapp';
            })(),
            'attendance_status' => $invitation->attendance_status,
            'checked_in_at' => $invitation->checked_in_at?->toIso8601String(),
        ];
    }
}
