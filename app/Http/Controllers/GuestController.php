<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\SmsTemplate;
use App\Models\WhatsAppTemplate;
use App\Services\ExcelImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GuestController extends Controller
{
    public function index(Request $request, Event $event)
    {
        $this->authorizeEvent($event);

        $query = $event->guests()->with(['invitation', 'latestWhatsAppMessage', 'latestSmsMessage']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%")
                    ->orWhere('unique_id', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        if ($cardType = $request->input('card_type')) {
            if ($cardType === 'double') {
                $query->where('amount_contributed', '>=', $event->double_card_minimum);
            } elseif ($cardType === 'single') {
                $query->where(function ($q) use ($event) {
                    $q->whereNull('amount_contributed')
                        ->orWhere('amount_contributed', '<', $event->double_card_minimum);
                });
            }
        }

        if ($rsvp = $request->input('rsvp')) {
            $query->whereHas('invitation', function ($q) use ($rsvp) {
                $q->where('rsvp_status', $rsvp);
            });
        }

        if ($messageStatus = $request->input('message_status')) {
            $statuses = match ($messageStatus) {
                'pending' => ['queued', 'failed'],
                'failed' => ['failed'],
                'sent' => ['accepted', 'sent'],
                'delivered' => ['delivered'],
                'read' => ['read'],
                default => [],
            };

            if ($statuses !== []) {
                $query->whereHas('latestWhatsAppMessage', fn ($q) => $q->whereIn('status', $statuses));
            }
        }

        if ($paymentStatus = $request->input('payment_status')) {
            match ($paymentStatus) {
                'paid' => $query->where('paid_amount', '>', 0)
                    ->where(function ($q) {
                        $q->where('amount_contributed', '<=', 0)
                            ->orWhereColumn('paid_amount', '>=', 'amount_contributed');
                    }),
                'partial' => $query->where('paid_amount', '>', 0)
                    ->where('amount_contributed', '>', 0)
                    ->whereColumn('paid_amount', '<', 'amount_contributed'),
                'overpaid' => $query->where('amount_contributed', '>', 0)
                    ->whereColumn('paid_amount', '>', 'amount_contributed'),
                'unpaid' => $query->where('paid_amount', '<=', 0),
                default => null,
            };
        }

        $query->orderBy('full_name')->orderBy('id');

        $perPage = $request->input('per_page', '25');

        if ($perPage === 'all') {
            $guests = $query->get();
        } else {
            $perPage = in_array((int) $perPage, [25, 50, 100, 250], true) ? (int) $perPage : 25;
            $guests = $query->paginate($perPage)->appends($request->query());
        }

        $whatsappTemplates = WhatsAppTemplate::orderBy('name')->orderBy('language')->get();
        $smsTemplates = SmsTemplate::where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('message_type')
            ->orderBy('label')
            ->get();

        $summary = [
            'total' => $event->guests()->count(),
            'invited' => $event->invitations()->whereIn('send_status', ['sent', 'delivered', 'read'])->count(),
            'attending' => $event->invitations()->where('rsvp_status', 'attending')->count(),
            'checked_in' => $event->invitations()->where('attendance_status', 'attended')->count(),
        ];

        return view('guests.index', compact('event', 'guests', 'perPage', 'whatsappTemplates', 'smsTemplates', 'summary'));
    }

    public function export(Event $event)
    {
        $this->authorizeEvent($event);

        $guests = $event->guests()->with(['invitation', 'latestWhatsAppMessage', 'latestSmsMessage'])->orderBy('full_name')->get();

        $headers = ['Unique ID', 'Full Name', 'Phone Number', 'Card Type', 'Pledged Amount', 'Amount Paid', 'Balance', 'Payment Status', 'Last Payment At', 'Category', 'Table', 'RSVP Status', 'Send Status', 'Last Message Type', 'Last Message Status', 'Last Message At', 'Last SMS Type', 'Last SMS Status', 'Last SMS At', 'Attendance'];

        $rows = $guests->map(function ($guest) use ($event) {
            return [
                $guest->unique_id,
                $guest->full_name,
                $guest->phone_number,
                $event->cardTypeForAmount((float) $guest->amount_contributed),
                $guest->amount_contributed,
                $guest->paid_amount,
                $guest->balance,
                $guest->payment_status,
                optional($guest->last_payment_at)->format('Y-m-d H:i') ?? '',
                $guest->category ?? '',
                $guest->table_number ?? '',
                $guest->invitation?->rsvp_status ?? 'N/A',
                $guest->invitation?->send_status ?? 'N/A',
                $guest->latestWhatsAppMessage?->message_type ?? 'N/A',
                $guest->latestWhatsAppMessage?->status ?? 'N/A',
                optional($guest->latestWhatsAppMessage?->status_updated_at)->format('Y-m-d H:i') ?? '',
                $guest->latestSmsMessage?->message_type ?? 'N/A',
                $guest->latestSmsMessage?->status ?? 'N/A',
                optional($guest->latestSmsMessage?->status_updated_at)->format('Y-m-d H:i') ?? '',
                $guest->invitation?->attendance_status ?? 'N/A',
            ];
        });

        $content = implode(',', $headers)."\n";
        foreach ($rows as $row) {
            $content .= implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', $v).'"', $row))."\n";
        }

        $filename = 'guests_'.$event->slug.'_'.date('Y-m-d').'.csv';

        return response($content)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}\"");
    }

    public function create(Event $event)
    {
        $this->authorizeEvent($event);

        return view('guests.create', compact('event'));
    }

    public function store(Request $request, Event $event)
    {
        $this->authorizeEvent($event);

        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'phone_number' => 'required|string|max:20',
            'amount_contributed' => 'nullable|numeric|min:0',
            'email' => 'nullable|email',
            'table_number' => 'nullable|string|max:50',
            'category' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ]);

        $validated['event_id'] = $event->id;
        $validated['card_type'] = $event->cardTypeForAmount((float) ($validated['amount_contributed'] ?? 0));
        if ($request->user()->canOverrideInvitationEligibility($event)) {
            $validated['invitation_eligible_override'] = $request->boolean('invitation_eligible_override');
        }
        $guest = Guest::create($validated);

        Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'qr_code_data' => $guest->unique_id,
        ]);

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => Auth::id(),
            'action' => 'guest_added',
            'description' => "Guest '{$guest->full_name}' was added.",
        ]);

        return redirect()->route('events.guests.index', $event)->with('success', 'Guest added successfully!');
    }

    public function edit(Event $event, Guest $guest)
    {
        $this->authorizeEvent($event);
        $this->ensureGuestBelongsToEvent($event, $guest);

        $guest->load('payments');

        return view('guests.edit', compact('event', 'guest'));
    }

    public function update(Request $request, Event $event, Guest $guest)
    {
        $this->authorizeEvent($event);
        $this->ensureGuestBelongsToEvent($event, $guest);

        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'phone_number' => 'required|string|max:20',
            'amount_contributed' => 'nullable|numeric|min:0',
            'email' => 'nullable|email',
            'table_number' => 'nullable|string|max:50',
            'category' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ]);

        $validated['card_type'] = $event->cardTypeForAmount((float) ($validated['amount_contributed'] ?? 0));
        if ($request->user()->canOverrideInvitationEligibility($event) && ($request->has('invitation_eligible_override') || $request->has('invitation_eligible_override_present'))) {
            $validated['invitation_eligible_override'] = $request->boolean('invitation_eligible_override');
        }
        $guest->update($validated);

        return redirect()->route('events.guests.index', $event)->with('success', 'Guest updated successfully!');
    }

    public function toggleInvitationEligibility(Request $request, Event $event, Guest $guest)
    {
        $this->authorizeEvent($event);
        $this->ensureGuestBelongsToEvent($event, $guest);
        abort_unless(
            $request->user()->canOverrideInvitationEligibility($event),
            403,
            'Only an administrator or the event owner can override invitation eligibility.'
        );

        $enabled = $request->has('invitation_eligible_override')
            ? $request->boolean('invitation_eligible_override')
            : ! (bool) $guest->invitation_eligible_override;

        $guest->update(['invitation_eligible_override' => $enabled]);

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => Auth::id(),
            'action' => 'guest_invitation_eligibility_updated',
            'description' => $enabled
                ? "Marked '{$guest->full_name}' as manually eligible for an invitation."
                : "Removed manual invitation eligibility override for '{$guest->full_name}'.",
        ]);

        $message = $enabled
            ? "{$guest->full_name} can now receive an invitation even without meeting the minimum payment."
            : "Removed manual invitation eligibility for {$guest->full_name}.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'invitation_eligible_override' => (bool) $guest->invitation_eligible_override,
                'qualifies' => $event->guestQualifiesForInvitation($guest),
            ]);
        }

        return back()->with('success', $message);
    }

    public function destroy(Event $event, Guest $guest)
    {
        $this->authorizeEvent($event);
        $this->ensureGuestBelongsToEvent($event, $guest);

        return redirect()->route('events.guests.index', $event)->with('success', 'Guest removed successfully!');
    }

    public function import(Request $request, Event $event)
    {
        $this->authorizeEvent($event);

        $request->validate([
            'file' => 'required|file|extensions:csv,xlsx,xls|max:10240',
        ]);

        $service = new ExcelImportService;
        $results = $service->import($request->file('file'), $event);

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => Auth::id(),
            'action' => 'guests_imported',
            'description' => "Imported {$results['success']} guests, {$results['failed']} failed.",
            'metadata' => $results,
        ]);

        if ($results['success'] > 0) {
            $message = "Successfully imported {$results['success']} guests.";
            if ($results['failed'] > 0) {
                $message .= " {$results['failed']} rows failed.";
            }

            return back()->with('success', $message)->with('import_errors', $results['errors']);
        }

        return back()->with('error', 'Import failed.')->with('import_errors', $results['errors']);
    }

    public function showImport(Event $event)
    {
        $this->authorizeEvent($event);

        return view('guests.import', compact('event'));
    }

    public function downloadTemplate()
    {
        $headers = ['Full Name', 'Phone Number', 'Pledged Amount', 'Amount Paid', 'Card Type', 'Email', 'Table Number', 'Category', 'Notes'];
        $sample = ['John Doe', '0712345678', '50000', '25000', 'single', 'john@email.com', 'Table 1', 'Family', 'VIP guest'];

        $content = implode(',', $headers)."\n".implode(',', $sample)."\n";

        return response($content)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', 'attachment; filename="guest_import_template.csv"');
    }

    private function ensureGuestBelongsToEvent(Event $event, Guest $guest): void
    {
        abort_unless($guest->event_id === $event->id, 404);
    }
}
