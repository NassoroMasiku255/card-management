<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\Invitation;
use Illuminate\Http\Request;

class MobileScannerController extends Controller
{
    public function events(Request $request)
    {
        $user = $request->user();

        $events = Event::query()
            ->where('status', 'active')
            ->when(! $user->isAdmin(), fn ($query) => $query->where(fn ($query) => $query
                ->where('user_id', $user->id)
                ->orWhereHas('users', fn ($query) => $query->whereKey($user->id))))
            ->withCount([
                'invitations as total_count',
                'invitations as checked_in_count' => fn ($query) => $query->where('attendance_status', 'attended'),
            ])
            ->orderBy('event_date')
            ->get();

        return response()->json([
            'events' => $events->map(fn (Event $event) => $this->eventPayload($event))->values(),
        ]);
    }

    public function show(Request $request, Event $event)
    {
        $this->authorizeScanner($request, $event);

        $recent = $event->invitations()
            ->where('attendance_status', 'attended')
            ->with('guest')
            ->latest('checked_in_at')
            ->limit(20)
            ->get();

        return response()->json([
            'event' => $this->eventPayload($event->loadCount([
                'invitations as total_count',
                'invitations as checked_in_count' => fn ($query) => $query->where('attendance_status', 'attended'),
            ])),
            'recent_check_ins' => $recent->map(fn (Invitation $invitation) => [
                'name' => $invitation->guest->full_name,
                'unique_id' => $invitation->guest->unique_id,
                'card_type' => $invitation->setRelation('event', $event)->cardType(),
                'checked_in_at' => $invitation->checked_in_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function verify(Request $request, Event $event)
    {
        $this->authorizeScanner($request, $event);

        $request->validate(['code' => 'required|string|max:255']);

        $invitation = $this->findInvitation($event, $request->input('code'));

        if (! $invitation) {
            return response()->json([
                'success' => false,
                'status' => 'not_found',
                'message' => 'Guest not found for this event.',
            ], 404);
        }

        $attended = $invitation->attendance_status === 'attended';

        return response()->json([
            'success' => true,
            'status' => $attended ? 'already_checked_in' : 'valid',
            'message' => $attended
                ? "{$invitation->guest->full_name} already checked in at {$invitation->checked_in_at?->format('H:i')}."
                : 'Guest verified.',
            'guest' => $this->guestPayload($event, $invitation),
        ]);
    }

    public function checkIn(Request $request, Event $event)
    {
        $this->authorizeScanner($request, $event);

        $request->validate(['invitation_id' => 'required|integer']);

        $invitation = Invitation::where('event_id', $event->id)
            ->whereKey($request->integer('invitation_id'))
            ->with('guest')
            ->first();

        if (! $invitation) {
            return response()->json([
                'success' => false,
                'status' => 'not_found',
                'message' => 'Guest not found for this event.',
            ], 404);
        }

        $updated = Invitation::whereKey($invitation->id)
            ->where('attendance_status', '!=', 'attended')
            ->update(['attendance_status' => 'attended', 'checked_in_at' => now()]);

        $invitation->refresh();

        if (! $updated) {
            return response()->json([
                'success' => false,
                'status' => 'already_checked_in',
                'message' => "{$invitation->guest->full_name} already checked in at {$invitation->checked_in_at?->format('H:i')}.",
                'guest' => $this->guestPayload($event, $invitation),
            ], 409);
        }

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => $request->user()->id,
            'action' => 'guest_checked_in',
            'description' => "Guest '{$invitation->guest->full_name}' checked in (mobile app).",
        ]);

        return response()->json([
            'success' => true,
            'status' => 'checked_in',
            'message' => "{$invitation->guest->full_name} checked in.",
            'guest' => $this->guestPayload($event, $invitation),
            'stats' => [
                'total' => $event->invitations()->count(),
                'checked_in' => $event->invitations()->where('attendance_status', 'attended')->count(),
            ],
        ]);
    }

    private function authorizeScanner(Request $request, Event $event): void
    {
        abort_unless($request->user()->canManageEvent($event), 403, 'You are not assigned to this event.');
        abort_unless($event->status === 'active', 403, 'This event is not active.');
    }

    /**
     * Accepts the full guest ID ("G2-ABCD1234"), only its last part ("abcd1234"),
     * or an invitation link ending in the guest ID.
     */
    private function findInvitation(Event $event, string $code): ?Invitation
    {
        $code = trim($code);

        if (preg_match('#/invitation/([^/?\#]+)#i', $code, $matches)) {
            $code = rawurldecode($matches[1]);
        }

        $code = strtoupper(preg_replace('/^(\{\{\s*1\s*\}\})+|\s+/', '', $code));

        if ($code === '') {
            return null;
        }

        $candidates = array_unique([$code, "G{$event->id}-{$code}"]);

        return Invitation::where('event_id', $event->id)
            ->whereIn('qr_code_data', $candidates)
            ->with('guest')
            ->first();
    }

    private function eventPayload(Event $event): array
    {
        return [
            'id' => $event->id,
            'name' => $event->name,
            'event_date' => $event->event_date?->toDateString(),
            'event_time' => $event->event_time,
            'location' => $event->location,
            'cover_image_url' => $event->cover_image_url,
            'total_count' => (int) ($event->total_count ?? 0),
            'checked_in_count' => (int) ($event->checked_in_count ?? 0),
        ];
    }

    private function guestPayload(Event $event, Invitation $invitation): array
    {
        $guest = $invitation->guest;
        $paid = (float) $guest->paid_amount;
        $pledged = (float) $guest->amount_contributed;
        $cardType = $invitation->setRelation('event', $event)->cardType();

        return [
            'invitation_id' => $invitation->id,
            'name' => $guest->full_name,
            'unique_id' => $guest->unique_id,
            'phone' => $guest->phone_number,
            'card_type' => $cardType,
            'people' => $cardType === 'double' ? 2 : 1,
            'table_number' => $guest->table_number,
            'category' => $guest->category,
            'paid_amount' => $paid,
            'pledged_amount' => $pledged,
            'balance' => max(0, $pledged - $paid),
            'qualifies' => $event->paidAmountQualifiesForInvitation($paid),
            'rsvp_status' => $invitation->rsvp_status,
            'attendance_status' => $invitation->attendance_status,
            'checked_in_at' => $invitation->checked_in_at?->toIso8601String(),
        ];
    }
}
