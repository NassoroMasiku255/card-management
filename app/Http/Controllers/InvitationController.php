<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\SmsTemplate;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use App\Services\CardStamper;
use App\Services\SwalaSmsService;
use App\Services\WhatsAppService;
use App\Support\Uploads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InvitationController extends Controller
{
    public function __construct(
        private readonly WhatsAppService $whatsapp,
        private readonly SwalaSmsService $sms,
    ) {}

    public function index(Request $request, Event $event)
    {
        $this->authorizeEvent($event);

        $invitations = $this->filteredInvitationsQuery($request, $event)
            ->paginate(25)
            ->appends($request->query());

        $whatsappTemplates = WhatsAppTemplate::orderBy('name')
            ->orderBy('language')
            ->get();

        return view('invitations.index', [
            'event' => $event,
            'invitations' => $invitations,
            'stats' => $this->sendStats($event),
            'whatsappTemplates' => $whatsappTemplates,
            'defaultInvitationTemplate' => $this->whatsapp->defaultInvitationTemplate(),
        ]);
    }

    public function export(Request $request, Event $event)
    {
        $this->authorizeEvent($event);

        $invitations = $this->filteredInvitationsQuery($request, $event)->get();

        return view('invitations.export', compact('event', 'invitations'));
    }

    public function card(Event $event, Guest $guest)
    {
        $this->authorizeEvent($event);

        $invitation = $guest->invitation;

        return view('invitations.card', compact('event', 'guest', 'invitation'));
    }

    public function updateCardTemplates(Request $request, Event $event)
    {
        $this->authorizeEvent($event);

        $request->validate([
            'card_template_image' => Uploads::cardTemplateValidationRules(),
            'stamp_guest_name' => 'nullable|boolean',
        ], Uploads::cardTemplateValidationMessages('card_template_image'));

        $updates = [];
        $oldTemplates = [];

        if ($request->hasFile('card_template_image')) {
            foreach (array_filter([$event->card_template_path, $event->single_card_template_path, $event->double_card_template_path]) as $existingTemplate) {
                $oldTemplates[] = $existingTemplate;
            }
            $updates['card_template_path'] = Uploads::store($request->file('card_template_image'), "events/card-templates/{$event->id}");
            $updates['single_card_template_path'] = null;
            $updates['double_card_template_path'] = null;
        }

        if ($request->has('stamp_guest_name') || $request->has('stamp_guest_name_present')) {
            $updates['stamp_guest_name'] = $request->boolean('stamp_guest_name');
        }

        if ($updates !== []) {
            $event->update($updates);
            $event->refresh();
        }

        $result = app(CardStamper::class)->propagateEventTemplates($event);

        foreach (array_unique($oldTemplates) as $oldTemplate) {
            Uploads::delete($oldTemplate);
        }

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => Auth::id(),
            'action' => 'card_templates_updated',
            'description' => "Updated event card template (stamp guest name: ".($event->stamp_guest_name ? 'yes' : 'no').") and stamped {$result['stamped']} eligible guest card(s).",
        ]);

        $message = $result['stamped'] > 0
            ? "Card template saved and stamped for {$result['stamped']} eligible guest(s)."
            : 'Card template settings saved.';

        if ($result['failed'] > 0) {
            $message .= " {$result['failed']} card(s) could not be stamped.";
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'result' => $result,
                'card_template_url' => $event->card_template_url,
                'stamp_guest_name' => (bool) $event->stamp_guest_name,
            ]);
        }

        return back()->with('success', $message);
    }

    public function uploadCard(Request $request, Event $event, Invitation $invitation)
    {
        $this->authorizeEvent($event);
        abort_unless($invitation->event_id === $event->id, 404);

        $this->validateCardImage($request);
        $request->validate([
            'card_type' => 'nullable|in:auto,single,double',
            'stamp_guest_name' => 'nullable|boolean',
        ]);

        if (! $request->hasFile('card_image')) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please select a valid image file to upload.',
                ], 422);
            }

            return back()->with('error', 'Please select a valid image file.');
        }

        $updates = [];

        if ($request->filled('card_type')) {
            $override = $request->input('card_type') === 'auto' ? null : $request->input('card_type');

            if ($override !== $invitation->card_type_override) {
                $updates['card_type_override'] = $override;
            }
        }

        if ($request->has('stamp_guest_name')) {
            $desiredName = $request->boolean('stamp_guest_name');
            if ($desiredName !== $invitation->shouldStampGuestName()) {
                $updates['stamp_guest_name'] = $desiredName;
            }
        }

        if ($updates !== []) {
            $invitation->update($updates);
        }

        $this->storeCardImage($request, $event, $invitation);

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => Auth::id(),
            'action' => 'card_image_uploaded',
            'description' => "Uploaded invitation card image for {$invitation->guest->full_name}.",
        ]);

        $invitation->refresh();

        $message = "Invitation card uploaded for {$invitation->guest->full_name}.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'card_image_url' => $invitation->card_image_url,
                'invitation' => $this->cardTypePayload($invitation),
            ]);
        }

        return back()->with('success', $message);
    }

    public function updateCardType(Request $request, Event $event, Invitation $invitation)
    {
        $this->authorizeEvent($event);
        abort_unless($invitation->event_id === $event->id, 404);

        $validated = $request->validate(['card_type' => 'required|in:auto,single,double']);
        $override = $validated['card_type'] === 'auto' ? null : $validated['card_type'];

        $invitation->setRelation('event', $event)->loadMissing('guest');
        $before = $invitation->cardType();
        $invitation->update(['card_type_override' => $override]);
        $after = $invitation->cardType();

        app(CardStamper::class)->restampIfTypeChanged($invitation);

        if ($before !== $after) {
            ActivityLog::create([
                'event_id' => $event->id,
                'user_id' => Auth::id(),
                'action' => 'card_type_changed',
                'description' => "Changed the card type for {$invitation->guest->full_name} from ".ucfirst($before).' to '.ucfirst($after).($override ? '.' : ' (by payment).'),
            ]);
        }

        $message = "{$invitation->guest->full_name} now has a ".ucfirst($after).' card'.($override ? '.' : ' (set by payment).');

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'invitation' => $this->cardTypePayload($invitation->refresh()),
            ]);
        }

        return back()->with('success', $message);
    }

    private function cardTypePayload(Invitation $invitation): array
    {
        return [
            'id' => $invitation->id,
            'card_image_url' => $invitation->card_image_url,
            'card_type' => $invitation->cardType(),
            'card_type_mode' => $invitation->card_type_override ?? 'auto',
            'stamp_guest_name' => $invitation->shouldStampGuestName(),
        ];
    }

    public function pending(Event $event)
    {
        $this->authorizeEvent($event);

        $this->authorizeMessageSending($event, Event::CHANNEL_WHATSAPP);

        $invitations = $event->invitations()
            ->where('send_status', 'pending')
            ->whereHas('guest', fn ($query) => $this->applyInvitationEligibility($query, $event))
            ->with('guest')
            ->get()
            ->sortBy(fn ($invitation) => $invitation->guest->full_name)
            ->values();

        return response()->json([
            'invitations' => $invitations->map(fn ($invitation) => [
                'id' => $invitation->id,
                'guest_id' => $invitation->guest_id,
                'guest_name' => $invitation->guest->full_name,
                'url' => route('events.invitations.send', [$event, $invitation]),
                'card_image_url' => $invitation->card_image_url,
            ]),
        ]);
    }

    public function send(Request $request, Event $event, Invitation $invitation)
    {
        $this->authorizeEvent($event);

        $this->authorizeMessageSending($event, Event::CHANNEL_WHATSAPP);

        if (! $this->qualifiesForInvitation($invitation->guest, $event)) {
            return $this->ineligibleInvitationResponse($request, $invitation->guest);
        }

        $request->validate([
            'template_name' => 'nullable|string|max:255',
            'template_language' => 'nullable|string|max:32',
            'stamp_guest_name' => 'nullable|boolean',
        ]);

        if (! $event->hasMessageBalance(Event::CHANNEL_WHATSAPP)) {
            return $this->insufficientBalanceResponse($request, Event::CHANNEL_WHATSAPP);
        }

        $this->validateCardImage($request);
        $this->applyStampGuestNameOption($request, $invitation);
        $this->storeCardImage($request, $event, $invitation);
        app(CardStamper::class)->syncForInvitation($invitation);
        $invitation->refresh();

        $templateName = $request->filled('template_name') ? $request->string('template_name')->toString() : null;
        $templateLanguage = $request->filled('template_language') ? $request->string('template_language')->toString() : null;

        $success = $this->whatsapp->sendInvitation($invitation, $templateName, $templateLanguage);

        $message = $success
            ? "Invitation sent to {$invitation->guest->full_name}!"
            : "Failed to send invitation to {$invitation->guest->full_name}.";

        if ($success) {
            ActivityLog::create([
                'event_id' => $event->id,
                'user_id' => Auth::id(),
                'action' => 'invitation_sent',
                'description' => "Invitation sent to {$invitation->guest->full_name}.",
            ]);
        }

        if ($request->wantsJson()) {
            return $this->invitationJsonResponse($event, $invitation, $success, $message);
        }

        return $success
            ? back()->with('success', $message)
            : back()->with('error', $message);
    }

    public function sendAll(Event $event)
    {
        $this->authorizeEvent($event);

        $this->authorizeMessageSending($event, Event::CHANNEL_WHATSAPP);

        $pendingInvitations = $event->invitations()
            ->where('send_status', 'pending')
            ->whereHas('guest', fn ($query) => $this->applyInvitationEligibility($query, $event))
            ->with('guest')
            ->get();

        if ($pendingInvitations->isEmpty()) {
            return back()->with('info', 'No pending invitations to send.');
        }

        if (! $event->hasMessageBalance(Event::CHANNEL_WHATSAPP)) {
            return back()->with('error', $this->insufficientBalanceMessage(Event::CHANNEL_WHATSAPP));
        }

        $sent = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($pendingInvitations as $invitation) {
            if (! $event->hasMessageBalance(Event::CHANNEL_WHATSAPP)) {
                $skipped = $pendingInvitations->count() - $sent - $failed;
                break;
            }

            app(CardStamper::class)->syncForInvitation($invitation);
            $invitation->refresh();

            if ($this->whatsapp->sendInvitation($invitation)) {
                $sent++;
            } else {
                $failed++;
            }
            usleep(500000); // 0.5 second delay between messages
        }

        ActivityLog::create([
            'event_id' => $event->id,
            'user_id' => Auth::id(),
            'action' => 'bulk_invitations_sent',
            'description' => "Bulk send: {$sent} sent, {$failed} failed.",
        ]);

        if ($skipped > 0) {
            return back()->with('error', "Sent {$sent} invitations. {$failed} failed. {$skipped} not sent: "
                .$this->insufficientBalanceMessage(Event::CHANNEL_WHATSAPP));
        }

        return back()->with('success', "Sent {$sent} invitations. {$failed} failed.");
    }

    public function resend(Request $request, Event $event, Invitation $invitation)
    {
        $this->authorizeEvent($event);

        $this->authorizeMessageSending($event, Event::CHANNEL_WHATSAPP);

        if (! $this->qualifiesForInvitation($invitation->guest, $event)) {
            return $this->ineligibleInvitationResponse($request, $invitation->guest);
        }

        $request->validate([
            'template_name' => 'nullable|string|max:255',
            'template_language' => 'nullable|string|max:32',
            'stamp_guest_name' => 'nullable|boolean',
        ]);

        if (! $event->hasMessageBalance(Event::CHANNEL_WHATSAPP)) {
            return $this->insufficientBalanceResponse($request, Event::CHANNEL_WHATSAPP);
        }

        $this->validateCardImage($request);
        $this->applyStampGuestNameOption($request, $invitation);
        $this->storeCardImage($request, $event, $invitation);
        app(CardStamper::class)->syncForInvitation($invitation);
        $invitation->refresh();

        $invitation->update(['send_status' => 'pending']);

        $templateName = $request->filled('template_name') ? $request->string('template_name')->toString() : null;
        $templateLanguage = $request->filled('template_language') ? $request->string('template_language')->toString() : null;

        $success = $this->whatsapp->sendInvitation($invitation, $templateName, $templateLanguage);

        $message = $success
            ? "Invitation resent to {$invitation->guest->full_name}!"
            : 'Failed to resend invitation.';

        if ($request->wantsJson()) {
            return $this->invitationJsonResponse($event, $invitation, $success, $message);
        }

        return $success
            ? back()->with('success', $message)
            : back()->with('error', $message);
    }

    public function sendMessage(Request $request, Event $event, Guest $guest)
    {
        $this->authorizeEvent($event);

        $channel = $request->input('channel', 'whatsapp');

        $this->authorizeMessageSending($event, $channel === 'sms' ? Event::CHANNEL_SMS : Event::CHANNEL_WHATSAPP);

        abort_unless($guest->event_id === $event->id, 404);

        $request->validate([
            'channel' => 'nullable|string|in:whatsapp,sms',
            'template_name' => $channel === 'sms' ? 'nullable|string' : 'required|string',
            'template_language' => 'nullable|string|max:32',
            'sms_template_id' => 'nullable|integer|exists:sms_templates,id',
            'message_type' => $channel === 'sms'
                ? 'required|string|in:reminder,invitation,event_thank_you,custom'
                : 'required|string|in:reminder,invitation,other',
        ]);

        if ($request->message_type === 'invitation' && ! $this->qualifiesForInvitation($guest, $event)) {
            return $this->ineligibleInvitationResponse($request, $guest);
        }

        if ($request->message_type === 'reminder' && $guest->isFullyPaid()) {
            return $this->alreadyPaidResponse($request, $guest);
        }

        $balanceChannel = $channel === 'sms' ? Event::CHANNEL_SMS : Event::CHANNEL_WHATSAPP;

        if (! $event->hasMessageBalance($balanceChannel)) {
            return $this->insufficientBalanceResponse($request, $balanceChannel);
        }

        $invitation = $guest->invitation;

        if (! $invitation) {
            $invitation = Invitation::create([
                'event_id' => $event->id,
                'guest_id' => $guest->id,
                'qr_code_data' => $guest->unique_id,
            ]);
        }

        if ($channel === 'sms') {
            $smsTemplate = $request->filled('sms_template_id')
                ? SmsTemplate::where('id', (int) $request->input('sms_template_id'))->where('is_active', true)->first()
                : null;

            $smsMessage = $this->sms->send($guest, $event, $request->message_type, $invitation, $smsTemplate);
            $success = $smsMessage->status === 'sent';
            $message = $success
                ? ucfirst(str_replace('_', ' ', $request->message_type))." SMS sent to {$guest->full_name}. Status: {$smsMessage->status_label}."
                : 'Failed to send '.str_replace('_', ' ', $request->message_type)." SMS to {$guest->full_name}."
                    .($smsMessage->failure_reason ? " ({$smsMessage->failure_reason})" : '');

            if ($success) {
                ActivityLog::create([
                    'event_id' => $event->id,
                    'user_id' => Auth::id(),
                    'action' => 'sms_message_sent',
                    'description' => ucfirst(str_replace('_', ' ', $request->message_type))." SMS sent to {$guest->full_name}.",
                ]);
            }

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => $success,
                    'message' => $message,
                    'guest_id' => $guest->id,
                    'status' => [
                        'state' => $smsMessage->status,
                        'label' => $smsMessage->status_label,
                        'badge_class' => $smsMessage->status_badge_class,
                        'message_type' => ucfirst(str_replace('_', ' ', $smsMessage->message_type)).' SMS',
                        'updated_at' => optional($smsMessage->status_updated_at)->diffForHumans(),
                        'error_message' => $smsMessage->error_message,
                        'failure_reason' => $smsMessage->failure_reason,
                    ],
                ], $success ? 200 : 422);
            }

            return $success
                ? back()->with('success', $message)
                : back()->with('error', $message);
        }

        if ($request->hasFile('card_image')) {
            $this->validateCardImage($request);
            $this->storeCardImage($request, $event, $invitation);
            $invitation->refresh();
        } elseif ($request->message_type === 'invitation') {
            app(CardStamper::class)->syncForInvitation($invitation);
            $invitation->refresh();
        }

        $templateName = $request->input('template_name');
        $templateLanguage = $request->input('template_language');

        $success = match ($request->message_type) {
            'reminder' => $this->whatsapp->sendReminder($guest, $invitation, $templateName, $templateLanguage),
            'invitation' => $this->whatsapp->sendInvitation($invitation, $templateName, $templateLanguage),
            default => $this->whatsapp->sendTemplateMessage(
                phone: $guest->formatted_phone,
                templateName: $templateName,
                languageCode: $templateLanguage ?: ($this->whatsappTemplateLanguage($templateName) ?: config('services.whatsapp.template_language', 'en_US')),
                imageUrl: $invitation?->card_image_url,
                bodyParameters: [
                    ['type' => 'text', 'text' => $guest->full_name],
                ],
                invitation: $invitation,
                messageType: $request->message_type,
                guest: $guest,
                event: $event,
            ),
        };

        $latestMessage = WhatsAppMessage::where('guest_id', $guest->id)->latest('id')->first();

        $message = $success
            ? ucfirst($request->message_type)." message sent to {$guest->full_name}! Status: "
                .($latestMessage?->status_label ?? 'Accepted').'.'
            : 'Failed to send '.$request->message_type." message to {$guest->full_name}."
                .($latestMessage?->failure_reason ? " ({$latestMessage->failure_reason})" : '');

        if ($success) {
            ActivityLog::create([
                'event_id' => $event->id,
                'user_id' => Auth::id(),
                'action' => 'whatsapp_message_sent',
                'description' => ucfirst($request->message_type)." message (template: {$request->template_name}) sent to {$guest->full_name}.",
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => $success,
                'message' => $message,
                'guest_id' => $guest->id,
                'status' => $latestMessage ? [
                    'state' => $latestMessage->status,
                    'label' => $latestMessage->status_label,
                    'badge_class' => $latestMessage->status_badge_class,
                    'message_type' => ucfirst($latestMessage->message_type),
                    'updated_at' => optional($latestMessage->status_updated_at)->diffForHumans(),
                    'error_message' => $latestMessage->error_message,
                    'failure_reason' => $latestMessage->failure_reason,
                ] : null,
            ]);
        }

        return $success
            ? back()->with('success', $message)
            : back()->with('error', $message);
    }

    public function sendSms(Request $request, Event $event, Invitation $invitation)
    {
        $this->authorizeEvent($event);
        $this->authorizeMessageSending($event, Event::CHANNEL_SMS);
        abort_unless($invitation->event_id === $event->id, 404);

        if (! $this->qualifiesForInvitation($invitation->guest, $event)) {
            return $this->ineligibleInvitationResponse($request, $invitation->guest);
        }

        if (! $event->hasMessageBalance(Event::CHANNEL_SMS)) {
            return $this->insufficientBalanceResponse($request, Event::CHANNEL_SMS);
        }

        $smsTemplate = $request->filled('sms_template_id')
            ? SmsTemplate::where('id', (int) $request->input('sms_template_id'))->where('is_active', true)->first()
            : null;

        $smsMessage = $this->sms->send($invitation->guest, $event, 'invitation', $invitation, $smsTemplate);
        $success = $smsMessage->status === 'sent';
        $message = $success
            ? "Invitation SMS sent to {$invitation->guest->full_name}."
            : "Failed to send invitation SMS to {$invitation->guest->full_name}.";

        if ($success) {
            ActivityLog::create([
                'event_id' => $event->id,
                'user_id' => Auth::id(),
                'action' => 'sms_message_sent',
                'description' => "Invitation SMS sent to {$invitation->guest->full_name}.",
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => $success,
                'message' => $message,
                'status' => [
                    'state' => $smsMessage->status,
                    'label' => $smsMessage->status_label,
                    'badge_class' => $smsMessage->status_badge_class,
                    'message_type' => 'Invitation SMS',
                    'updated_at' => optional($smsMessage->status_updated_at)->diffForHumans(),
                    'error_message' => $smsMessage->error_message,
                    'failure_reason' => $smsMessage->failure_reason,
                ],
            ], $success ? 200 : 422);
        }

        return $success
            ? back()->with('success', $message)
            : back()->with('error', $message.($smsMessage->failure_reason ? " ({$smsMessage->failure_reason})" : ''));
    }

    private function invitationJsonResponse(Event $event, Invitation $invitation, bool $success, string $message)
    {
        $invitation->refresh()->load('latestInvitationMessage');

        return response()->json([
            'success' => $success,
            'message' => $message,
            'invitation' => [
                'id' => $invitation->id,
                'send_status' => $invitation->send_status,
                'sent_at' => optional($invitation->sent_at)->format('d/m H:i'),
                'card_image_url' => $invitation->card_image_url,
                'stamp_guest_name' => $invitation->shouldStampGuestName(),
                'whatsapp_status' => $invitation->latestInvitationMessage ? [
                    'label' => $invitation->latestInvitationMessage->status_label,
                    'badge_class' => $invitation->latestInvitationMessage->status_badge_class,
                    'error_code' => $invitation->latestInvitationMessage->error_code,
                    'error_message' => $invitation->latestInvitationMessage->error_message,
                    'failure_reason' => $invitation->latestInvitationMessage->failure_reason,
                ] : null,
            ],
            'stats' => $this->sendStats($event),
        ]);
    }

    private function validateCardImage(Request $request): void
    {
        $request->validate([
            'card_image' => Uploads::cardImageValidationRules(),
        ], Uploads::cardImageValidationMessages('card_image'));
    }

    private function applyStampGuestNameOption(Request $request, Invitation $invitation): void
    {
        if (! $request->has('stamp_guest_name')) {
            return;
        }

        $desired = $request->boolean('stamp_guest_name');

        if ($desired !== $invitation->shouldStampGuestName()) {
            $invitation->update(['stamp_guest_name' => $desired]);
        }
    }

    private function storeCardImage(Request $request, Event $event, Invitation $invitation): void
    {
        if (! $request->hasFile('card_image')) {
            return;
        }

        $path = Uploads::store($request->file('card_image'), "invitation-cards/{$event->id}");
        $oldPaths = array_unique(array_filter([$invitation->card_image_path, $invitation->card_original_path]));

        $invitation->update([
            'card_image_path' => $path,
            'card_original_path' => $path,
            'card_stamped_type' => null,
        ]);

        app(CardStamper::class)->stamp($invitation);

        foreach ($oldPaths as $oldPath) {
            Uploads::delete($oldPath);
        }
    }

    /**
     * Send-status breakdown for the event, resolved in a single grouped query
     * instead of one COUNT per status.
     */
    private function sendStats(Event $event): array
    {
        $counts = $event->invitations()
            ->whereHas('guest', fn ($query) => $this->applyInvitationEligibility($query, $event))
            ->select('send_status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('send_status')
            ->pluck('aggregate', 'send_status');

        return [
            'total' => (int) $counts->sum(),
            'sent' => (int) $counts->get('sent', 0)
                + (int) $counts->get('delivered', 0)
                + (int) $counts->get('read', 0),
            'pending' => (int) $counts->get('pending', 0),
            'failed' => (int) $counts->get('failed', 0),
        ];
    }

    private function filteredInvitationsQuery(Request $request, Event $event)
    {
        $query = $event->invitations()
            ->with(['guest', 'latestInvitationMessage', 'latestSmsMessage'])
            ->whereHas('guest', fn ($query) => $this->applyInvitationEligibility($query, $event));

        if ($search = trim((string) $request->input('search'))) {
            $query->whereHas('guest', function ($guest) use ($search) {
                $guest->where(function ($q) use ($search) {
                    $q->where('full_name', 'like', "%{$search}%")
                        ->orWhere('phone_number', 'like', "%{$search}%")
                        ->orWhere('unique_id', 'like', "%{$search}%");
                });
            });
        }

        $sendStatuses = match ($request->input('send_status')) {
            'pending' => ['pending'],
            'failed' => ['failed'],
            'sent' => ['sent'],
            'delivered' => ['delivered'],
            'read' => ['read'],
            default => [],
        };

        if ($sendStatuses !== []) {
            $query->whereIn('send_status', $sendStatuses);
        }

        if (in_array($rsvp = $request->input('rsvp'), ['pending', 'attending', 'not_attending'], true)) {
            $query->where('rsvp_status', $rsvp);
        }

        return $query
            ->orderBy(Guest::select('full_name')->whereColumn('guests.id', 'invitations.guest_id'))
            ->orderBy('invitations.id');
    }

    private function qualifiesForInvitation(Guest $guest, Event $event): bool
    {
        return $event->guestQualifiesForInvitation($guest);
    }

    private function applyInvitationEligibility($query, Event $event): void
    {
        $event->applyInvitationEligibilityFilter($query);
    }

    private function ineligibleInvitationResponse(Request $request, Guest $guest)
    {
        $message = "{$guest->full_name} has not paid the minimum amount required for an invitation.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
            ], 422);
        }

        return back()->with('error', $message);
    }

    private function alreadyPaidResponse(Request $request, Guest $guest)
    {
        $message = "{$guest->full_name} has already paid in full, so no reminder was sent.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'reason' => 'already_paid',
            ], 422);
        }

        return back()->with('error', $message);
    }

    private function insufficientBalanceMessage(string $channel): string
    {
        $label = Event::MESSAGE_CHANNELS[$channel];

        return "This event has no {$label} message balance left. Add {$label} balance on the Messages page to continue sending.";
    }

    private function insufficientBalanceResponse(Request $request, string $channel)
    {
        $message = $this->insufficientBalanceMessage($channel);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'reason' => 'insufficient_balance',
            ], 422);
        }

        return back()->with('error', $message);
    }

    private function whatsappTemplateLanguage(string $templateName): ?string
    {
        return WhatsAppTemplate::where('name', $templateName)->value('language');
    }
}
