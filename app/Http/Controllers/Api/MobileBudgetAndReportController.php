<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\EventMessageBalanceController;
use App\Models\Event;
use App\Models\EventBudgetItem;
use App\Models\GuestPayment;
use App\Models\SmsMessage;
use App\Models\WhatsAppMessage;
use App\Services\EventBudgetService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class MobileBudgetAndReportController extends Controller
{
    public function __construct(private readonly EventBudgetService $budgetService) {}

    public function budgetIndex(Request $request, Event $event)
    {
        abort_unless($request->user()->canManageEvent($event), 403);
        $event->loadMissing('guests');

        $budget = $this->budgetService->summary($event);
        $totalPledged = round((float) $event->guests->sum('amount_contributed'), 2);
        $totalCollected = round((float) $event->guests->sum('paid_amount'), 2);

        return response()->json([
            'categories' => EventBudgetItem::CATEGORIES,
            'summary' => [
                'total_budget' => $budget['totalBudget'],
                'total_paid' => $budget['totalPaid'],
                'outstanding' => $budget['outstanding'],
                'paid_rate' => $budget['paidRate'],
                'estimated_guests' => $budget['estimatedGuests'],
                'cost_per_guest' => $budget['costPerGuest'],
                'total_pledged' => $totalPledged,
                'total_collected' => $totalCollected,
                'funding_gap' => round(max(0, $budget['totalBudget'] - $totalPledged), 2),
                'available_after_vendors' => round($totalCollected - $budget['totalPaid'], 2),
            ],
            'items' => $event->budgetItems()->orderBy('sort_order')->orderBy('id')->get()->map(fn (EventBudgetItem $item) => [
                'id' => $item->id,
                'category' => $item->category,
                'service_name' => $item->service_name,
                'vendor_name' => $item->vendor_name,
                'vendor_contact_name' => $item->vendor_contact_name,
                'vendor_phone' => $item->vendor_phone,
                'vendor_email' => $item->vendor_email,
                'total_price' => (float) $item->total_price,
                'paid_amount' => (float) $item->paid_amount,
                'balance' => (float) $item->balance,
                'due_date' => $item->due_date?->toDateString(),
                'notes' => $item->notes,
            ])->values(),
        ]);
    }

    public function budgetStore(Request $request, Event $event)
    {
        abort_unless($request->user()->canManageEvent($event), 403);

        $validated = $request->validate([
            'category' => 'required|string|max:100',
            'service_name' => 'required|string|max:255',
            'vendor_name' => 'nullable|string|max:255',
            'vendor_contact_name' => 'nullable|string|max:255',
            'vendor_phone' => 'nullable|string|max:40',
            'vendor_email' => 'nullable|email|max:255',
            'total_price' => 'required|numeric|min:0',
            'paid_amount' => 'nullable|numeric|min:0',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        $validated['event_id'] = $event->id;
        $validated['paid_amount'] = $validated['paid_amount'] ?? 0;
        $validated['sort_order'] = ((int) $event->budgetItems()->max('sort_order')) + 1;

        $item = EventBudgetItem::create($validated);

        return response()->json(['message' => 'Budget item added.', 'item' => $item], 201);
    }

    public function budgetUpdate(Request $request, Event $event, EventBudgetItem $budgetItem)
    {
        abort_unless($request->user()->canManageEvent($event), 403);
        abort_unless($budgetItem->event_id === $event->id, 404);

        $validated = $request->validate([
            'category' => 'sometimes|required|string|max:100',
            'service_name' => 'sometimes|required|string|max:255',
            'vendor_name' => 'nullable|string|max:255',
            'vendor_contact_name' => 'nullable|string|max:255',
            'vendor_phone' => 'nullable|string|max:40',
            'vendor_email' => 'nullable|email|max:255',
            'total_price' => 'sometimes|required|numeric|min:0',
            'paid_amount' => 'nullable|numeric|min:0',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        $budgetItem->update($validated);

        return response()->json(['message' => 'Budget item updated.', 'item' => $budgetItem->fresh()]);
    }

    public function budgetDestroy(Request $request, Event $event, EventBudgetItem $budgetItem)
    {
        abort_unless($request->user()->canManageEvent($event), 403);
        abort_unless($budgetItem->event_id === $event->id, 404);

        $budgetItem->delete();

        return response()->json(['message' => 'Budget item deleted.']);
    }

    public function budgetEstimatedGuests(Request $request, Event $event)
    {
        abort_unless($request->user()->canManageEvent($event), 403);

        $validated = $request->validate([
            'estimated_guests' => 'nullable|integer|min:1|max:100000',
        ]);

        $event->update(['estimated_guests' => $validated['estimated_guests'] ?? null]);

        return response()->json(['message' => 'Estimated guests updated.', 'estimated_guests' => $event->estimated_guests]);
    }

    public function paymentReport(Request $request, Event $event)
    {
        abort_unless($request->user()->canManageEvent($event), 403);

        $guests = $event->guests()->with(['invitation', 'payments'])->orderBy('full_name')->get();

        $totalPledged = round($guests->sum(fn ($g) => $g->pledged_amount), 2);
        $totalPaid = round($guests->sum(fn ($g) => (float) $g->paid_amount), 2);
        $outstanding = round(max(0, $totalPledged - $totalPaid), 2);
        $collectionRate = $totalPledged > 0
            ? (int) min(100, round(($totalPaid / $totalPledged) * 100))
            : ($totalPaid > 0 ? 100 : 0);

        $statusCounts = ['paid' => 0, 'partial' => 0, 'unpaid' => 0, 'overpaid' => 0];
        foreach ($guests as $guest) {
            $statusCounts[$guest->payment_status]++;
        }

        $categoryBreakdown = $guests
            ->groupBy(fn ($g) => trim((string) ($g->category ?: 'Uncategorized')))
            ->map(function (Collection $group, string $category) {
                $pledged = round($group->sum(fn ($g) => $g->pledged_amount), 2);
                $paid = round($group->sum(fn ($g) => (float) $g->paid_amount), 2);

                return [
                    'category' => $category,
                    'guests' => $group->count(),
                    'pledged' => $pledged,
                    'paid' => $paid,
                    'balance' => round(max(0, $pledged - $paid), 2),
                ];
            })
            ->sortByDesc('pledged')
            ->values();

        $recentPayments = GuestPayment::where('event_id', $event->id)
            ->with('guest:id,full_name')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (GuestPayment $p) => [
                'id' => $p->id,
                'guest_name' => $p->guest?->full_name,
                'amount' => (float) $p->amount,
                'method' => $p->method,
                'reference' => $p->reference,
                'paid_at' => $p->paid_at?->toDateString(),
            ]);

        return response()->json([
            'summary' => [
                'total_guests' => $guests->count(),
                'total_pledged' => $totalPledged,
                'total_paid' => $totalPaid,
                'outstanding' => $outstanding,
                'collection_rate' => $collectionRate,
                'status_counts' => $statusCounts,
                'singles' => $guests->where('card_type', 'single')->count(),
                'doubles' => $guests->where('card_type', 'double')->count(),
                'estimated_attendance' => $guests->sum(fn ($g) => $g->estimated_attendees),
                'confirmed_attendance' => $guests->filter(fn ($g) => $g->invitation?->rsvp_status === 'attending')->sum(fn ($g) => $g->estimated_attendees),
            ],
            'category_breakdown' => $categoryBreakdown,
            'recent_payments' => $recentPayments,
        ]);
    }

    public function messageReport(Request $request, Event $event)
    {
        abort_unless($request->user()->canManageEvent($event), 403);

        $channel = (string) $request->query('channel', 'all');

        $waOutbound = WhatsAppMessage::where('event_id', $event->id)
            ->where('direction', 'outbound')
            ->with('guest:id,full_name')
            ->orderByDesc('id')
            ->get();

        $smsOutbound = SmsMessage::where('event_id', $event->id)
            ->with('guest:id,full_name')
            ->orderByDesc('id')
            ->get();

        $waStats = [
            'sent' => $waOutbound->count(),
            'delivered' => $waOutbound->whereIn('status', ['delivered', 'read'])->count(),
            'read' => $waOutbound->where('status', 'read')->count(),
            'failed' => $waOutbound->where('status', 'failed')->count(),
            'balance' => (int) $event->whatsapp_balance,
        ];

        $smsStats = [
            'sent' => $smsOutbound->count(),
            'delivered' => $smsOutbound->where('status', 'delivered')->count(),
            'failed' => $smsOutbound->where('status', 'failed')->count(),
            'balance' => (int) $event->sms_balance,
        ];

        $logs = collect();
        if ($channel === 'all' || $channel === 'whatsapp') {
            foreach ($waOutbound->take(50) as $m) {
                $logs->push([
                    'channel' => 'whatsapp',
                    'id' => $m->id,
                    'guest_name' => $m->guest?->full_name,
                    'phone' => $m->phone_number,
                    'message_type' => $m->message_type,
                    'template_name' => $m->template_name,
                    'status' => $m->status,
                    'error_message' => $m->error_message,
                    'created_at' => $m->created_at?->toIso8601String(),
                ]);
            }
        }
        if ($channel === 'all' || $channel === 'sms') {
            foreach ($smsOutbound->take(50) as $m) {
                $logs->push([
                    'channel' => 'sms',
                    'id' => $m->id,
                    'guest_name' => $m->guest?->full_name,
                    'phone' => $m->phone_number,
                    'message_type' => $m->message_type,
                    'template_name' => $m->template_name,
                    'status' => $m->status,
                    'error_message' => $m->error_message,
                    'created_at' => $m->created_at?->toIso8601String(),
                ]);
            }
        }

        return response()->json([
            'whatsapp' => $waStats,
            'sms' => $smsStats,
            'messages' => $logs->sortByDesc('created_at')->take(60)->values(),
        ]);
    }

    public function buyMessagesInfo(Request $request, Event $event)
    {
        abort_unless($request->user()->canManageEvent($event), 403);

        return response()->json([
            'whatsapp_balance' => (int) $event->whatsapp_balance,
            'sms_balance' => (int) $event->sms_balance,
            'channels' => Event::MESSAGE_CHANNELS,
            'networks' => EventMessageBalanceController::MOBILE_NETWORKS,
            'packages' => EventMessageBalanceController::PACKAGES,
        ]);
    }

    public function buyMessagesSubmit(Request $request, Event $event)
    {
        abort_unless($request->user()->canManageEvent($event), 403);

        $request->validate([
            'channel' => ['required', Rule::in(array_keys(Event::MESSAGE_CHANNELS))],
            'quantity' => 'required|integer|min:1|max:1000000',
            'network' => ['required', Rule::in(array_keys(EventMessageBalanceController::MOBILE_NETWORKS))],
            'phone_number' => 'required|string|max:20',
        ]);

        return response()->json([
            'coming_soon' => true,
            'message' => 'Online mobile-money top-up is coming soon. Nothing was charged—please contact support to top up your message balance.',
        ]);
    }
}
