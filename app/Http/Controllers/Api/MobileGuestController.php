<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\Guest;
use App\Models\GuestPayment;
use App\Models\Invitation;
use App\Models\SmsMessage;
use App\Models\SmsTemplate;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use App\Services\CardStamper;
use App\Services\SwalaSmsService;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MobileGuestController extends Controller
{
    public function index(Request $request, Event $event)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);

        $search = trim((string) $request->query('search', ''));
        $paymentStatus = (string) $request->query('payment_status', 'all');

        $query = $event->guests()
            ->with(['invitation', 'payments' => fn ($q) => $q->orderByDesc('paid_at')->orderByDesc('id')])
            ->orderBy('full_name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%")
                    ->orWhere('unique_id', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        $guests = $query->get();

        if ($paymentStatus !== 'all') {
            $guests = $guests->filter(fn (Guest $g) => $g->payment_status === $paymentStatus)->values();
        }

        $latestWa = WhatsAppMessage::where('event_id', $event->id)
            ->orderByDesc('id')
            ->get()
            ->unique('guest_id')
            ->keyBy('guest_id');

        $latestSms = SmsMessage::where('event_id', $event->id)
            ->orderByDesc('id')
            ->get()
            ->unique('guest_id')
            ->keyBy('guest_id');

        return response()->json([
            'can_send_whatsapp' => $user->canSendOnEvent($event, Event::CHANNEL_WHATSAPP),
            'can_send_sms' => $user->canSendOnEvent($event, Event::CHANNEL_SMS),
            'whatsapp_balance' => (int) $event->whatsapp_balance,
            'sms_balance' => (int) $event->sms_balance,
            'whatsapp_templates' => WhatsAppTemplate::approved()->orderBy('name')->get(['id', 'name', 'language', 'body_text']),
            'sms_templates' => SmsTemplate::where('is_active', true)->orderByDesc('is_default')->orderBy('label')->get(['id', 'name', 'label', 'message_type', 'body']),
            'guests' => $guests->map(fn (Guest $g) => $this->guestPayload($event, $g, $latestWa->get($g->id), $latestSms->get($g->id)))->values(),
        ]);
    }

    public function store(Request $request, Event $event)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);

        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'phone_number' => 'required|string|max:30',
            'email' => 'nullable|email|max:255',
            'amount_contributed' => 'nullable|numeric|min:0',
            'paid_amount' => 'nullable|numeric|min:0',
            'table_number' => 'nullable|string|max:50',
            'category' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);

        $guest = DB::transaction(function () use ($event, $user, $validated) {
            $paid = (float) ($validated['paid_amount'] ?? 0);
            $guest = $event->guests()->create([
                'full_name' => $validated['full_name'],
                'phone_number' => $validated['phone_number'],
                'email' => $validated['email'] ?? null,
                'amount_contributed' => (float) ($validated['amount_contributed'] ?? 0),
                'paid_amount' => $paid,
                'table_number' => $validated['table_number'] ?? null,
                'category' => $validated['category'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($paid > 0) {
                $guest->payments()->create([
                    'event_id' => $event->id,
                    'user_id' => $user->id,
                    'amount' => $paid,
                    'method' => 'cash',
                    'paid_at' => now()->toDateString(),
                    'notes' => 'Initial payment',
                ]);
            }

            return $guest;
        });

        $this->syncGuestInvitation($event, $guest->fresh());

        return response()->json([
            'message' => 'Guest added successfully.',
            'guest' => $this->guestPayload($event, $guest->fresh(['invitation', 'payments'])),
        ], 201);
    }

    public function update(Request $request, Event $event, Guest $guest)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);
        abort_unless($guest->event_id === $event->id, 404);

        $validated = $request->validate([
            'full_name' => 'sometimes|required|string|max:255',
            'phone_number' => 'sometimes|required|string|max:30',
            'email' => 'nullable|email|max:255',
            'amount_contributed' => 'nullable|numeric|min:0',
            'table_number' => 'nullable|string|max:50',
            'category' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ]);

        $guest->update($validated);
        $this->syncGuestInvitation($event, $guest->fresh());

        return response()->json([
            'message' => 'Guest updated successfully.',
            'guest' => $this->guestPayload($event, $guest->fresh(['invitation', 'payments'])),
        ]);
    }

    public function destroy(Request $request, Event $event, Guest $guest)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);
        abort_unless($guest->event_id === $event->id, 404);

        $guest->delete();

        return response()->json(['message' => 'Guest removed.']);
    }

    public function toggleEligibility(Request $request, Event $event, Guest $guest)
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $event->user_id === $user->id, 403, 'Only the event owner can override invitation eligibility.');
        abort_unless($guest->event_id === $event->id, 404);

        $guest->update([
            'invitation_eligible_override' => ! (bool) $guest->invitation_eligible_override,
        ]);

        $this->syncGuestInvitation($event, $guest->fresh());

        return response()->json([
            'message' => $guest->invitation_eligible_override
                ? 'Guest manually marked eligible for invitation.'
                : 'Manual eligibility override removed.',
            'guest' => $this->guestPayload($event, $guest->fresh(['invitation', 'payments'])),
        ]);
    }

    public function storePayment(Request $request, Event $event, Guest $guest, WhatsAppService $whatsApp)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);
        abort_unless($guest->event_id === $event->id, 404);

        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'method' => 'required|in:cash,mobile_money,bank,cheque,other',
            'reference' => 'nullable|string|max:255',
            'paid_at' => 'nullable|date|before_or_equal:today',
            'notes' => 'nullable|string|max:1000',
        ]);

        $payment = DB::transaction(function () use ($event, $guest, $user, $validated) {
            $payment = $guest->payments()->create([
                'event_id' => $event->id,
                'user_id' => $user->id,
                'amount' => $validated['amount'],
                'method' => $validated['method'],
                'reference' => $validated['reference'] ?? null,
                'paid_at' => $validated['paid_at'] ?? now()->toDateString(),
                'notes' => $validated['notes'] ?? null,
            ]);

            $totalPaid = (float) $guest->payments()->sum('amount');
            $guest->update(['paid_amount' => $totalPaid]);

            return $payment;
        });

        $this->syncGuestInvitation($event, $guest->fresh());

        if ($event->payment_thank_you_enabled && $event->hasMessageBalance(Event::CHANNEL_WHATSAPP)) {
            try {
                $whatsApp->sendPaymentThankYou($guest->fresh(), $payment);
            } catch (\Throwable) {
            }
        }

        return response()->json([
            'message' => 'Payment recorded successfully.',
            'guest' => $this->guestPayload($event, $guest->fresh(['invitation', 'payments'])),
        ], 201);
    }

    public function destroyPayment(Request $request, Event $event, Guest $guest, GuestPayment $payment)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);
        abort_unless($guest->event_id === $event->id && $payment->guest_id === $guest->id, 404);

        DB::transaction(function () use ($guest, $payment) {
            $payment->delete();
            $guest->update(['paid_amount' => (float) $guest->payments()->sum('amount')]);
        });

        $this->syncGuestInvitation($event, $guest->fresh());

        return response()->json([
            'message' => 'Payment deleted.',
            'guest' => $this->guestPayload($event, $guest->fresh(['invitation', 'payments'])),
        ]);
    }

    public function sendMessage(Request $request, Event $event, Guest $guest, WhatsAppService $whatsApp, SwalaSmsService $sms)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);
        abort_unless($guest->event_id === $event->id, 404);

        $validated = $request->validate([
            'channel' => 'required|in:whatsapp,sms',
            'message_type' => 'nullable|in:reminder,invitation,event_thank_you,custom',
            'template_name' => 'nullable|string|max:120',
            'template_language' => 'nullable|string|max:20',
            'sms_template_id' => 'nullable|integer|exists:sms_templates,id',
        ]);

        $messageType = $validated['message_type'] ?? 'reminder';

        if ($validated['channel'] === 'whatsapp') {
            abort_unless($user->canSendOnEvent($event, Event::CHANNEL_WHATSAPP), 403, 'You do not have WhatsApp sending permission for this event.');
            if (! $event->hasMessageBalance(Event::CHANNEL_WHATSAPP)) {
                return response()->json(['message' => 'No WhatsApp message balance remaining for this event.'], 422);
            }

            $ok = $whatsApp->sendReminder(
                $guest,
                $guest->invitation,
                $validated['template_name'] ?? null,
                $validated['template_language'] ?? null
            );

            return response()->json([
                'success' => $ok,
                'message' => $ok ? 'WhatsApp message sent.' : 'Failed to send WhatsApp message.',
                'whatsapp_balance' => (int) $event->fresh()->whatsapp_balance,
            ], $ok ? 200 : 422);
        }

        abort_unless($user->canSendOnEvent($event, Event::CHANNEL_SMS), 403, 'You do not have SMS sending permission for this event.');
        if (! $event->hasMessageBalance(Event::CHANNEL_SMS)) {
            return response()->json(['message' => 'No SMS balance remaining for this event.'], 422);
        }

        if ($messageType === 'reminder' && $guest->balance <= 0) {
            return response()->json(['message' => 'This guest has already paid in full.'], 422);
        }

        $smsTemplate = ! empty($validated['sms_template_id'])
            ? SmsTemplate::where('is_active', true)->find($validated['sms_template_id'])
            : null;

        $msg = $sms->send($guest, $event, $messageType, $guest->invitation, $smsTemplate);
        $ok = in_array($msg->status, ['sent', 'delivered'], true);

        return response()->json([
            'success' => $ok,
            'message' => $ok ? 'Normal SMS sent.' : ($msg->error_message ?: 'Failed to send Normal SMS.'),
            'sms_balance' => (int) $event->fresh()->sms_balance,
        ], $ok ? 200 : 422);
    }

    private function guestPayload(Event $event, Guest $guest, ?WhatsAppMessage $lastWa = null, ?SmsMessage $lastSms = null): array
    {
        return [
            'id' => $guest->id,
            'unique_id' => $guest->unique_id,
            'full_name' => $guest->full_name,
            'phone_number' => $guest->phone_number,
            'email' => $guest->email,
            'amount_contributed' => (float) $guest->amount_contributed,
            'paid_amount' => (float) $guest->paid_amount,
            'balance' => (float) $guest->balance,
            'payment_status' => $guest->payment_status,
            'card_type' => $guest->card_type,
            'table_number' => $guest->table_number,
            'category' => $guest->category,
            'notes' => $guest->notes,
            'invitation_eligible_override' => (bool) $guest->invitation_eligible_override,
            'qualifies_for_invitation' => $event->guestQualifiesForInvitation($guest),
            'invitation_id' => $guest->invitation?->id,
            'rsvp_status' => $guest->invitation?->rsvp_status,
            'attendance_status' => $guest->invitation?->attendance_status,
            'last_whatsapp_status' => $lastWa?->status,
            'last_sms_status' => $lastSms?->status,
            'payments' => $guest->relationLoaded('payments')
                ? $guest->payments->map(fn (GuestPayment $p) => [
                    'id' => $p->id,
                    'amount' => (float) $p->amount,
                    'method' => $p->method,
                    'reference' => $p->reference,
                    'paid_at' => $p->paid_at?->toDateString(),
                    'notes' => $p->notes,
                ])->values()
                : [],
        ];
    }

    private function syncGuestInvitation(Event $event, Guest $guest): void
    {
        $invitation = Invitation::firstOrCreate(
            ['event_id' => $event->id, 'guest_id' => $guest->id],
            [
                'qr_code_data' => $guest->unique_id,
                'send_status' => 'pending',
                'rsvp_status' => 'pending',
                'attendance_status' => 'not_attended',
            ]
        );

        app(CardStamper::class)->syncForInvitation($invitation->fresh(['event', 'guest']));
    }
}
