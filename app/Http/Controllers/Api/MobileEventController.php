<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\EventPaymentMethod;
use App\Models\Guest;
use App\Models\SmsMessage;
use App\Models\SmsTemplate;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use App\Services\SwalaSmsService;
use App\Services\WhatsAppService;
use App\Support\Uploads;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MobileEventController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        Event::autoCloseExpired();

        $status = (string) $request->query('status', 'active');
        $search = trim((string) $request->query('search', ''));
        $sort = (string) $request->query('sort', 'date_asc');
        $today = now()->toDateString();

        $query = Event::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->where(fn ($q) => $q
                ->where('user_id', $user->id)
                ->orWhereHas('users', fn ($q) => $q->whereKey($user->id))))
            ->withCount(['guests', 'invitations', 'paymentMethods'])
            ->withSum('guests', 'amount_contributed')
            ->withSum('guests', 'paid_amount');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('hall', 'like', "%{$search}%");
            });
        }

        if ($status === 'active') {
            $query->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('event_date')->orWhereDate('event_date', '>=', $today));
        } elseif ($status === 'closed') {
            $query->where('status', 'completed');
        } elseif (in_array($status, ['draft', 'cancelled'], true)) {
            $query->where('status', $status);
        }

        match ($sort) {
            'date_desc' => $query->orderByDesc('event_date'),
            'guests_desc' => $query->orderByDesc('guests_count'),
            'collected_desc' => $query->orderByDesc('guests_sum_paid_amount'),
            'name_asc' => $query->orderBy('name'),
            default => $query->orderBy('event_date'),
        };

        $events = $query->get();

        return response()->json([
            'events' => $events->map(fn (Event $event) => $this->summaryPayload($event, $user))->values(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'event_date' => 'required|date',
            'event_time' => 'nullable|string|max:20',
            'location' => 'required|string|max:255',
            'hall' => 'nullable|string|max:255',
            'theme_color' => 'nullable|string|max:20',
            'accent_color' => 'nullable|string|max:20',
            'status' => 'nullable|in:draft,active,completed,cancelled',
            'single_card_minimum' => 'nullable|numeric|min:0',
            'double_card_minimum' => 'nullable|numeric|min:0',
            'contact_1_name' => 'nullable|string|max:255',
            'contact_1_phone' => 'nullable|string|max:30',
            'contact_2_name' => 'nullable|string|max:255',
            'contact_2_phone' => 'nullable|string|max:30',
            'cover_image' => 'nullable|image|max:5120',
        ]);

        $validated['user_id'] = $user->id;
        $validated['slug'] = Str::slug($validated['name']).'-'.Str::lower(Str::random(6));
        $validated['status'] = $validated['status'] ?? 'active';

        if ($request->hasFile('cover_image')) {
            $validated['cover_image'] = Uploads::store($request->file('cover_image'), 'events/covers');
        }

        $event = Event::create($validated);

        $event->users()->syncWithoutDetaching([
            $user->id => [
                'can_send_whatsapp' => true,
                'can_send_sms' => true,
            ],
        ]);

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => $user->id,
            'action' => 'event_created',
            'description' => "Event '{$event->name}' created from mobile app.",
        ]);

        return response()->json([
            'message' => 'Event created successfully.',
            'event' => $this->detailPayload($event->fresh(), $user),
        ], 201);
    }

    public function show(Request $request, Event $event)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403, 'You do not have access to this event.');

        return response()->json([
            'event' => $this->detailPayload($event, $user),
        ]);
    }

    public function update(Request $request, Event $event)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403, 'You do not have access to this event.');

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'event_date' => 'sometimes|required|date',
            'event_time' => 'nullable|string|max:20',
            'location' => 'sometimes|required|string|max:255',
            'hall' => 'nullable|string|max:255',
            'theme_color' => 'nullable|string|max:20',
            'accent_color' => 'nullable|string|max:20',
            'status' => 'sometimes|in:draft,active,completed,cancelled',
            'single_card_minimum' => 'nullable|numeric|min:0',
            'double_card_minimum' => 'nullable|numeric|min:0',
            'contact_1_name' => 'nullable|string|max:255',
            'contact_1_phone' => 'nullable|string|max:30',
            'contact_2_name' => 'nullable|string|max:255',
            'contact_2_phone' => 'nullable|string|max:30',
            'cover_image' => 'nullable|image|max:5120',
        ]);

        if ($request->hasFile('cover_image')) {
            if ($event->cover_image) {
                Uploads::delete($event->cover_image);
            }
            $validated['cover_image'] = Uploads::store($request->file('cover_image'), 'events/covers');
        }

        $event->update($validated);

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => $user->id,
            'action' => 'event_updated',
            'description' => "Event '{$event->name}' updated from mobile app.",
        ]);

        return response()->json([
            'message' => 'Event updated successfully.',
            'event' => $this->detailPayload($event->fresh(), $user),
        ]);
    }

    public function destroy(Request $request, Event $event)
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $event->user_id === $user->id, 403, 'Only the event owner can delete this event.');

        $event->delete();

        return response()->json(['message' => 'Event deleted successfully.']);
    }

    public function storePaymentMethod(Request $request, Event $event)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403, 'You do not have access to this event.');

        if ($event->paymentMethods()->count() >= EventPaymentMethod::MAX_PER_EVENT) {
            return response()->json([
                'message' => 'You can add at most '.EventPaymentMethod::MAX_PER_EVENT.' payment accounts per event.',
            ], 422);
        }

        $validated = $request->validate([
            'payment_name' => 'required|string|max:255',
            'payment_number' => 'required|string|max:100',
            'account_holder' => 'nullable|string|max:255',
        ]);

        $method = $event->paymentMethods()->create($validated);

        return response()->json([
            'message' => 'Payment account added.',
            'payment_method' => $method,
        ], 201);
    }

    public function destroyPaymentMethod(Request $request, Event $event, EventPaymentMethod $paymentMethod)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403, 'You do not have access to this event.');
        abort_unless($paymentMethod->event_id === $event->id, 404);

        $paymentMethod->delete();

        return response()->json(['message' => 'Payment account removed.']);
    }

    public function closingSummary(Request $request, Event $event)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403, 'You do not have access to this event.');

        $scope = (string) $request->query('scope', 'invited');
        $guests = $event->guests()->with('invitation')->orderBy('full_name')->get();

        $filtered = $guests->filter(function (Guest $guest) use ($scope, $event) {
            return match ($scope) {
                'attended' => $guest->invitation?->attendance_status === 'attended',
                'eligible' => $event->guestQualifiesForInvitation($guest),
                default => $guest->invitation !== null,
            };
        })->values();

        $sentWaIds = WhatsAppMessage::where('event_id', $event->id)
            ->where('message_type', 'event_thank_you')
            ->whereIn('status', ['sent', 'delivered', 'read'])
            ->pluck('guest_id')
            ->unique()
            ->all();

        $sentSmsIds = SmsMessage::where('event_id', $event->id)
            ->where('message_type', 'event_thank_you')
            ->whereIn('status', ['sent', 'delivered'])
            ->pluck('guest_id')
            ->unique()
            ->all();

        return response()->json([
            'event_status' => $event->status,
            'can_close' => $user->isAdmin() || $event->user_id === $user->id,
            'can_send_whatsapp' => $user->canSendOnEvent($event, Event::CHANNEL_WHATSAPP),
            'can_send_sms' => $user->canSendOnEvent($event, Event::CHANNEL_SMS),
            'whatsapp_balance' => (int) $event->whatsapp_balance,
            'sms_balance' => (int) $event->sms_balance,
            'whatsapp_templates' => WhatsAppTemplate::approved()->orderBy('name')->get(['id', 'name', 'language', 'body_text']),
            'sms_templates' => SmsTemplate::where('is_active', true)->orderByDesc('is_default')->orderBy('label')->get(['id', 'name', 'label', 'message_type', 'body']),
            'guests' => $filtered->map(fn (Guest $guest) => [
                'id' => $guest->id,
                'full_name' => $guest->full_name,
                'phone_number' => $guest->phone_number,
                'attended' => $guest->invitation?->attendance_status === 'attended',
                'whatsapp_thanked' => in_array($guest->id, $sentWaIds, true),
                'sms_thanked' => in_array($guest->id, $sentSmsIds, true),
            ])->values(),
        ]);
    }

    public function sendThankYou(Request $request, Event $event, Guest $guest, WhatsAppService $whatsApp, SwalaSmsService $sms)
    {
        $user = $request->user();
        abort_unless($user->canManageEvent($event), 403);
        abort_unless($guest->event_id === $event->id, 404);

        $validated = $request->validate([
            'channel' => 'required|in:whatsapp,sms',
            'template_name' => 'nullable|string|max:120',
            'template_language' => 'nullable|string|max:20',
            'sms_template_id' => 'nullable|integer|exists:sms_templates,id',
        ]);

        if ($validated['channel'] === 'whatsapp') {
            abort_unless($user->canSendOnEvent($event, Event::CHANNEL_WHATSAPP), 403, 'You do not have WhatsApp sending permission for this event.');
            if (! $event->hasMessageBalance(Event::CHANNEL_WHATSAPP)) {
                return response()->json(['message' => 'No WhatsApp message balance remaining for this event.'], 422);
            }
            if (empty($validated['template_name'])) {
                return response()->json(['message' => 'Select a WhatsApp template first.'], 422);
            }

            $ok = $whatsApp->sendEventThankYou(
                $guest,
                $guest->invitation,
                $validated['template_name'],
                $validated['template_language'] ?? null
            );

            return response()->json([
                'success' => $ok,
                'message' => $ok ? 'WhatsApp thank-you sent.' : 'Failed to send WhatsApp thank-you.',
            ], $ok ? 200 : 422);
        }

        abort_unless($user->canSendOnEvent($event, Event::CHANNEL_SMS), 403, 'You do not have SMS sending permission for this event.');
        if (! $event->hasMessageBalance(Event::CHANNEL_SMS)) {
            return response()->json(['message' => 'No SMS balance remaining for this event.'], 422);
        }

        $smsTemplate = ! empty($validated['sms_template_id'])
            ? SmsTemplate::where('is_active', true)->find($validated['sms_template_id'])
            : null;

        $msg = $sms->send($guest, $event, 'event_thank_you', $guest->invitation, $smsTemplate);
        $ok = in_array($msg->status, ['sent', 'delivered'], true);

        return response()->json([
            'success' => $ok,
            'message' => $ok ? 'SMS thank-you sent.' : ($msg->error_message ?: 'Failed to send SMS thank-you.'),
        ], $ok ? 200 : 422);
    }

    public function close(Request $request, Event $event)
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $event->user_id === $user->id, 403, 'Only the event owner can close this event.');

        $event->update(['status' => 'completed']);

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => $user->id,
            'action' => 'event_closed',
            'description' => "Event '{$event->name}' marked as closed.",
        ]);

        return response()->json(['message' => 'Event closed.', 'status' => $event->status]);
    }

    public function reopen(Request $request, Event $event)
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $event->user_id === $user->id, 403, 'Only the event owner can reopen this event.');

        $event->update(['status' => 'active']);

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => $user->id,
            'action' => 'event_reopened',
            'description' => "Event '{$event->name}' reopened.",
        ]);

        return response()->json(['message' => 'Event reopened.', 'status' => $event->status]);
    }

    private function summaryPayload(Event $event, User $user): array
    {
        return [
            'id' => $event->id,
            'name' => $event->name,
            'description' => $event->description,
            'event_date' => $event->event_date?->toDateString(),
            'event_time' => $event->event_time,
            'location' => $event->location,
            'hall' => $event->hall,
            'status' => $event->status,
            'cover_image_url' => $event->cover_image_url,
            'card_template_url' => $event->card_template_url,
            'guests_count' => (int) ($event->guests_count ?? 0),
            'invitations_count' => (int) ($event->invitations_count ?? 0),
            'payment_methods_count' => (int) ($event->payment_methods_count ?? 0),
            'total_pledged' => round((float) ($event->guests_sum_amount_contributed ?? 0), 2),
            'total_collected' => round((float) ($event->guests_sum_paid_amount ?? 0), 2),
            'whatsapp_balance' => (int) $event->whatsapp_balance,
            'sms_balance' => (int) $event->sms_balance,
            'is_owner' => $user->isAdmin() || $event->user_id === $user->id,
            'can_send_whatsapp' => $user->canSendOnEvent($event, Event::CHANNEL_WHATSAPP),
            'can_send_sms' => $user->canSendOnEvent($event, Event::CHANNEL_SMS),
        ];
    }

    private function detailPayload(Event $event, User $user): array
    {
        $event->load(['paymentMethods' => fn ($q) => $q->orderBy('id')]);
        $guests = $event->guests()->with('invitation')->get();

        $totalPledged = round((float) $guests->sum('amount_contributed'), 2);
        $totalCollected = round((float) $guests->sum('paid_amount'), 2);
        $attendedCount = $guests->filter(fn (Guest $g) => $g->invitation?->attendance_status === 'attended')->count();

        return [
            'id' => $event->id,
            'name' => $event->name,
            'description' => $event->description,
            'event_date' => $event->event_date?->toDateString(),
            'event_time' => $event->event_time,
            'location' => $event->location,
            'hall' => $event->hall,
            'status' => $event->status,
            'theme_color' => $event->theme_color,
            'accent_color' => $event->accent_color,
            'single_card_minimum' => (float) ($event->single_card_minimum ?? 0),
            'double_card_minimum' => (float) ($event->double_card_minimum ?? 0),
            'estimated_guests' => $event->estimated_guests,
            'stamp_guest_name' => (bool) $event->stamp_guest_name,
            'cover_image_url' => $event->cover_image_url,
            'card_template_url' => $event->card_template_url,
            'whatsapp_balance' => (int) $event->whatsapp_balance,
            'sms_balance' => (int) $event->sms_balance,
            'max_payment_methods' => EventPaymentMethod::MAX_PER_EVENT,
            'is_owner' => $user->isAdmin() || $event->user_id === $user->id,
            'can_send_whatsapp' => $user->canSendOnEvent($event, Event::CHANNEL_WHATSAPP),
            'can_send_sms' => $user->canSendOnEvent($event, Event::CHANNEL_SMS),
            'stats' => [
                'total_guests' => $guests->count(),
                'invitations_count' => $guests->filter(fn (Guest $g) => $g->invitation !== null)->count(),
                'attended_count' => $attendedCount,
                'total_pledged' => $totalPledged,
                'total_collected' => $totalCollected,
                'outstanding' => round(max(0, $totalPledged - $totalCollected), 2),
            ],
            'payment_methods' => $event->paymentMethods->map(fn (EventPaymentMethod $m) => [
                'id' => $m->id,
                'payment_name' => $m->payment_name,
                'payment_number' => $m->payment_number,
                'account_holder' => $m->account_holder,
            ])->values(),
            'contacts' => $event->contactPersons(),
        ];
    }
}
