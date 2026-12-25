<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Guest;
use App\Models\GuestPayment;
use App\Models\Invitation;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    public const REPLY_ATTENDING = 'attending';

    public const REPLY_NOT_ATTENDING = 'not_attending';

    public const REPLY_VIEW = 'view';

    private string $apiUrl;

    private string $phoneNumberId;

    private string $businessAccountId;

    private string $accessToken;

    private string $templateName;

    private string $templateLanguage;

    private string $defaultImageUrl;

    private string $reminderTemplateName;

    private string $reminderTemplateLanguage;

    private string $reminderLanguagePolicy;

    private string $reminderPaymentDetails;

    private string $reminderAmountPrefix;

    private string $paymentTemplateName;

    private string $paymentTemplateLanguage;

    public function __construct()
    {
        $this->apiUrl = config('services.whatsapp.api_url') ?? 'https://graph.facebook.com/v25.0';
        $this->phoneNumberId = (string) (config('services.whatsapp.phone_number_id') ?? '');
        $this->businessAccountId = (string) (config('services.whatsapp.business_account_id') ?? '1088196013963166');
        $this->accessToken = (string) (config('services.whatsapp.access_token') ?? '');
        $this->templateName = (string) (config('services.whatsapp.template_name') ?? 'wedding_invitation');
        $this->templateLanguage = (string) (config('services.whatsapp.template_language') ?? 'en_US');
        $this->defaultImageUrl = (string) (config('services.whatsapp.default_image_url') ?? '');
        $this->reminderTemplateName = (string) (config('services.whatsapp.reminder_template_name') ?? 'reminder_sw');
        $this->reminderTemplateLanguage = (string) (config('services.whatsapp.reminder_template_language') ?? 'sw');
        $this->reminderLanguagePolicy = (string) (config('services.whatsapp.reminder_language_policy') ?? 'deterministic');
        $this->reminderPaymentDetails = (string) (config('services.whatsapp.reminder_payment_details') ?? '');
        $this->reminderAmountPrefix = (string) (config('services.whatsapp.reminder_amount_prefix') ?? 'Mchango');
        $this->paymentTemplateName = (string) (config('services.whatsapp.payment_template_name') ?? 'payment_notification');
        $this->paymentTemplateLanguage = (string) (config('services.whatsapp.payment_template_language') ?? 'en');
    }

    /**
     * Fetch and synchronize message templates from Meta WhatsApp Business API into local database.
     */
    public function syncTemplates(): array
    {
        $accountId = $this->businessAccountId ?: $this->phoneNumberId;
        if (empty($this->accessToken) || empty($accountId)) {
            throw new \RuntimeException('WhatsApp access token or Business Account ID is not configured.');
        }

        $url = rtrim($this->apiUrl, '/')."/{$accountId}/message_templates";
        $synced = 0;
        $nextUrl = $url.'?limit=100';

        while ($nextUrl) {
            $response = Http::withToken($this->accessToken)
                ->acceptJson()
                ->get($nextUrl);

            if (! $response->successful()) {
                $errorMsg = $response->json('error.message') ?? $response->body();
                Log::channel('whatsapp')->error('Failed to fetch WhatsApp templates', [
                    'status' => $response->status(),
                    'error' => $errorMsg,
                ]);
                throw new \RuntimeException("WhatsApp API error: {$errorMsg}");
            }

            $data = $response->json('data') ?? [];

            foreach ($data as $item) {
                if (empty($item['name']) || empty($item['language'])) {
                    continue;
                }

                $components = $item['components'] ?? [];
                $bodyText = null;
                $headerType = null;

                foreach ($components as $component) {
                    $type = strtoupper((string) ($component['type'] ?? ''));
                    if ($type === 'BODY') {
                        $bodyText = $component['text'] ?? null;
                    } elseif ($type === 'HEADER') {
                        $headerType = strtoupper((string) ($component['format'] ?? 'TEXT'));
                    }
                }

                WhatsAppTemplate::updateOrCreate(
                    [
                        'name' => $item['name'],
                        'language' => $item['language'],
                    ],
                    [
                        'template_id' => $item['id'] ?? null,
                        'category' => $item['category'] ?? null,
                        'status' => strtoupper((string) ($item['status'] ?? 'APPROVED')),
                        'components' => $components,
                        'body_text' => $bodyText,
                        'header_type' => $headerType,
                        'synced_at' => now(),
                    ]
                );

                $synced++;
            }

            $nextUrl = $response->json('paging.next');
        }

        return [
            'success' => true,
            'count' => $synced,
            'message' => "Successfully synced {$synced} template(s) from WhatsApp.",
        ];
    }

    /**
     * Send the invitation to a guest as a WhatsApp template message.
     *
     * The payload follows the selected template's actual body placeholders and
     * URL button position so different approved invitation templates can be used.
     */
    public function sendInvitation(Invitation $invitation, ?string $templateName = null, ?string $templateLanguage = null): bool
    {
        $guest = $invitation->guest;
        $event = $invitation->event;

        $template = $templateName ?: $this->templateName;
        $dbTemplate = $templateName
            ? $this->resolveInvitationTemplate($template, $templateLanguage)
            : $this->defaultInvitationTemplate();

        if ($dbTemplate) {
            $template = $dbTemplate->name;
        }

        $language = $templateLanguage
            ?: $dbTemplate?->language
            ?: $this->templateLanguage;

        $imageUrl = (! $dbTemplate || strtoupper((string) $dbTemplate->header_type) === 'IMAGE')
            ? ($invitation->card_image_url
                ?: ($event->cover_image_url ?: $this->defaultImageUrl))
            : null;

        $values = $this->invitationParameterValues($invitation);
        $bodyParameters = array_map(
            fn (string $key) => ['type' => 'text', 'text' => (string) $values[$key]],
            $this->invitationParameterKeys($dbTemplate?->body_text)
        );

        $buttonParameters = $this->invitationQuickReplyButtons($dbTemplate, $invitation);

        return $this->sendTemplateMessage(
            phone: $guest->formatted_phone,
            templateName: $template,
            languageCode: $language,
            imageUrl: $imageUrl,
            bodyParameters: $bodyParameters,
            invitation: $invitation,
            messageType: 'invitation',
            buttonParameters: $buttonParameters,
        );
    }

    public function defaultInvitationTemplate(): ?WhatsAppTemplate
    {
        $configured = WhatsAppTemplate::where('name', $this->templateName)->first();

        if ($configured) {
            return $configured;
        }

        $templates = WhatsAppTemplate::approved()->get();

        return $templates->first(fn (WhatsAppTemplate $template) => $this->templateBodyParameterCount($template->body_text) === 5
                && $this->templateHasViewButton($template))
            ?? $templates->first(fn (WhatsAppTemplate $template) => $this->templateHasViewButton($template))
            ?? $templates->first();
    }

    private function resolveInvitationTemplate(string $template, ?string $language): ?WhatsAppTemplate
    {
        $query = WhatsAppTemplate::where('name', $template);

        if ($language) {
            $match = (clone $query)->where('language', $language)->first();

            if ($match) {
                return $match;
            }
        }

        return $query->first();
    }

    private function invitationParameterValues(Invitation $invitation): array
    {
        $guest = $invitation->guest;
        $event = $invitation->event;

        return [
            'name' => $guest->full_name,
            'event' => $event->name,
            'date' => $event->event_date->format('d-M-Y'),
            'venue' => $this->invitationVenue($event),
            'time' => (string) ($event->event_time ?? ''),
            'code' => (string) $invitation->qr_code_data,
            'link' => route('invitation.public', $invitation->qr_code_data),
        ];
    }

    private function invitationParameterKeys(?string $bodyText): array
    {
        return match ($this->templateBodyParameterCount($bodyText)) {
            1 => ['name'],
            2 => ['name', 'code'],
            3 => ['name', 'event', 'date'],
            4 => ['name', 'code', 'date', 'link'],
            0, 5 => ['name', 'event', 'date', 'venue', 'time'],
            default => array_slice(['name', 'event', 'date', 'venue', 'time', 'code', 'link'], 0, $this->templateBodyParameterCount($bodyText)),
        };
    }

    private function templateBodyParameterCount(?string $bodyText): int
    {
        if (! $bodyText) {
            return 0;
        }

        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $bodyText, $matches);

        return empty($matches[1]) ? 0 : max(array_map('intval', $matches[1]));
    }

    private function templateButtons(?WhatsAppTemplate $template): array
    {
        foreach ($template?->components ?? [] as $component) {
            if (strtoupper((string) ($component['type'] ?? '')) === 'BUTTONS') {
                return $component['buttons'] ?? [];
            }
        }

        return [];
    }

    private function templateHasViewButton(?WhatsAppTemplate $template): bool
    {
        foreach ($this->templateButtons($template) as $button) {
            if (strtoupper((string) ($button['type'] ?? '')) === 'QUICK_REPLY'
                && $this->resolveReplyAction((string) ($button['text'] ?? '')) === self::REPLY_VIEW) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tag each quick-reply button with a payload naming the invitation
     * (rsvp_yes_{id}, rsvp_no_{id}, view_{id}) so the webhook knows which
     * guest replied even when one phone number has several invitations.
     */
    private function invitationQuickReplyButtons(?WhatsAppTemplate $template, Invitation $invitation): array
    {
        $buttons = [];

        foreach ($this->templateButtons($template) as $index => $button) {
            if (strtoupper((string) ($button['type'] ?? '')) !== 'QUICK_REPLY') {
                continue;
            }

            $payload = match ($this->resolveReplyAction((string) ($button['text'] ?? ''))) {
                self::REPLY_ATTENDING => 'rsvp_yes_'.$invitation->id,
                self::REPLY_NOT_ATTENDING => 'rsvp_no_'.$invitation->id,
                self::REPLY_VIEW => 'view_'.$invitation->id,
                default => null,
            };

            if ($payload) {
                $buttons[] = [
                    'sub_type' => 'quick_reply',
                    'index' => (string) $index,
                    'parameters' => [['type' => 'payload', 'payload' => $payload]],
                ];
            }
        }

        return $buttons;
    }

    private function invitationVenue(Event $event): string
    {
        return trim(implode(' ', array_filter([
            $event->hall,
            $event->location,
        ])));
    }

    /**
     * Send the configured reminder template.
     * Supports both the 4-slot template ({{1}} name, {{2}} amount, {{3}} event,
     * {{4}} combined payment details) and multi-slot templates such as the 8-slot
     * template where {{4}}..{{8}} each hold one event payment method (up to 5,
     * with any unused slots sent as a zero-width blank so Meta accepts them).
     */
    public function sendReminder(Guest $guest, ?Invitation $invitation = null, ?string $templateName = null, ?string $templateLanguage = null): bool
    {
        $event = $guest->event;

        $template = $templateName ?: $this->reminderTemplateName;
        $dbTemplate = $template ? $this->resolveInvitationTemplate($template, $templateLanguage) : null;
        $language = $templateLanguage ?: ($dbTemplate?->language ?: $this->reminderTemplateLanguage);

        $bodyParameters = [
            ['type' => 'text', 'text' => $guest->full_name],
            ['type' => 'text', 'text' => $this->formatContribution($guest)],
            ['type' => 'text', 'text' => $event?->name ?? ''],
        ];

        $slotCount = $this->templateBodyParameterCount($dbTemplate?->body_text);
        if ($slotCount > 4) {
            foreach ($this->paymentMethodSlots($event, $slotCount - 3) as $slotText) {
                $bodyParameters[] = ['type' => 'text', 'text' => $slotText];
            }
        } else {
            $bodyParameters[] = ['type' => 'text', 'text' => $this->paymentDetails($event)];
        }

        return $this->sendTemplateMessage(
            phone: $guest->formatted_phone,
            templateName: $template,
            languageCode: $language,
            imageUrl: null,
            bodyParameters: $bodyParameters,
            invitation: $invitation,
            messageType: 'reminder',
            languagePolicy: $this->reminderLanguagePolicy,
            guest: $guest,
            event: $event,
        );
    }

    /**
     * Send the payment thank-you template. The payment_notification template
     * expects four body parameters in this exact order:
     *   1. guest full name
     *   2. event name
     *   3. amount just paid (e.g. "TSh 40,000")
     *   4. final sentence (remaining balance, or a completion message)
     */
    public function sendPaymentThankYou(Guest $guest, GuestPayment $payment): bool
    {
        $event = $guest->event ?? $payment->event;

        if (empty($guest->formatted_phone)) {
            return false;
        }

        $template = $this->paymentTemplateName;
        $language = $this->paymentTemplateLanguage;

        $dbTemplate = WhatsAppTemplate::where('name', $template)->first();
        if ($dbTemplate) {
            $language = $dbTemplate->language;
        }

        $remaining = max(0, $guest->balance);
        $finalSentence = $remaining > 0
            ? '📌 *Kiasi kilichobaki:* TSh '.number_format($remaining, 0)
            : '✅ *Hali:* Umekamilisha mchango wako wote';

        $bodyParameters = [
            ['type' => 'text', 'text' => $guest->full_name],
            ['type' => 'text', 'text' => $event?->name ?? ''],
            ['type' => 'text', 'text' => 'TSh '.number_format((float) $payment->amount, 0)],
            ['type' => 'text', 'text' => $finalSentence],
        ];

        return $this->sendTemplateMessage(
            phone: $guest->formatted_phone,
            templateName: $template,
            languageCode: $language,
            imageUrl: null,
            bodyParameters: $bodyParameters,
            messageType: 'payment_thank_you',
            guest: $guest,
            event: $event,
        );
    }

    /**
     * Send the post-event thank-you template to an invited guest.
     * Template name and language are selected from the synced WhatsApp templates list.
     * Body parameters:
     *   1. guest full name
     *   2. event / team name
     */
    public function sendEventThankYou(
        Guest $guest,
        ?Invitation $invitation = null,
        ?string $templateName = null,
        ?string $templateLanguage = null
    ): bool {
        $event = $guest->event ?? $invitation?->event;

        if (empty($guest->formatted_phone) || empty($templateName)) {
            return false;
        }

        $language = $templateLanguage;

        if (! $language) {
            $dbTemplate = WhatsAppTemplate::where('name', $templateName)->first();
            $language = $dbTemplate?->language ?: 'sw';
        }

        $bodyParameters = [
            ['type' => 'text', 'text' => $guest->full_name],
            ['type' => 'text', 'text' => $event?->name ?? ''],
        ];

        return $this->sendTemplateMessage(
            phone: $guest->formatted_phone,
            templateName: $templateName,
            languageCode: $language,
            imageUrl: null,
            bodyParameters: $bodyParameters,
            invitation: $invitation,
            messageType: 'event_thank_you',
            languagePolicy: $this->reminderLanguagePolicy,
            guest: $guest,
            event: $event,
        );
    }

    /**
     * Generic sender: phone number, template name, language, header image
     * and body parameter values are all taken as request-time inputs
     * (backed by config for the Bearer token / API URL) rather than hardcoded.
     *
     * Every attempt is persisted in whatsapp_messages before the HTTP call so
     * failed requests are visible and webhook statuses can be matched by id.
     */
    public function sendTemplateMessage(
        string $phone,
        string $templateName,
        string $languageCode,
        ?string $imageUrl,
        array $bodyParameters = [],
        ?Invitation $invitation = null,
        string $messageType = 'invitation',
        string $languagePolicy = 'deterministic',
        ?Guest $guest = null,
        ?Event $event = null,
        array $buttonParameters = [],
    ): bool {
        $components = [];

        if (! empty($imageUrl)) {
            $components[] = [
                'type' => 'header',
                'parameters' => [
                    [
                        'type' => 'image',
                        'image' => ['link' => $imageUrl],
                    ],
                ],
            ];
        }

        if (! empty($bodyParameters)) {
            $components[] = [
                'type' => 'body',
                'parameters' => $this->sanitizeBodyParameters($bodyParameters),
            ];
        }

        $buttons = isset($buttonParameters['sub_type']) || isset($buttonParameters['parameters'])
            ? [$buttonParameters]
            : $buttonParameters;

        foreach ($buttons as $button) {
            $components[] = [
                'type' => 'button',
                'sub_type' => $button['sub_type'] ?? 'quick_reply',
                'index' => (string) ($button['index'] ?? '0'),
                'parameters' => $this->sanitizeBodyParameters($button['parameters'] ?? []),
            ];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => [
                    'policy' => $languagePolicy,
                    'code' => $languageCode,
                ],
                'components' => $components,
            ],
        ];

        // Every message is paid for from the event's WhatsApp balance. The
        // credit is reserved up front and given back if Meta rejects the send.
        $billedEvent = $event ?? $invitation?->event ?? $guest?->event;

        if ($billedEvent && ! $billedEvent->reserveMessageCredit(Event::CHANNEL_WHATSAPP)) {
            Log::channel('whatsapp')->warning('WhatsApp message blocked: event has no WhatsApp balance', [
                'event_id' => $billedEvent->id,
                'to' => $phone,
                'template' => $templateName,
                'message_type' => $messageType,
            ]);

            return false;
        }

        $message = WhatsAppMessage::create([
            'event_id' => $invitation?->event_id ?? $event?->id ?? $guest?->event_id,
            'guest_id' => $invitation?->guest_id ?? $guest?->id,
            'invitation_id' => $invitation?->id,
            'message_type' => $messageType,
            'to_phone' => $phone,
            'template_name' => $templateName,
            'language_code' => $languageCode,
            'language_policy' => $languagePolicy,
            'status' => WhatsAppMessage::STATUS_QUEUED,
            'payload' => $payload,
        ]);

        $creditSpent = false;

        try {
            $response = Http::withToken($this->accessToken)
                ->post("{$this->apiUrl}/{$this->phoneNumberId}/messages", $payload);

            if ($response->successful()) {
                $messageId = $response->json('messages.0.id');

                // Meta accepted the message, so the reserved credit is now spent.
                $billedEvent?->recordMessageUsage(Event::CHANNEL_WHATSAPP, $messageType, Auth::id());
                $creditSpent = true;

                $message->update([
                    'whatsapp_message_id' => $messageId,
                    'status' => WhatsAppMessage::STATUS_ACCEPTED,
                    'response' => $response->json(),
                    'status_updated_at' => now(),
                ]);

                if ($invitation && $messageType === 'invitation') {
                    $invitation->markAsSent($messageId);
                }

                Log::channel('whatsapp')->info('WhatsApp template message accepted', [
                    'to' => $phone,
                    'template' => $templateName,
                    'message_id' => $messageId,
                    'whatsapp_message_id' => $message->id,
                    'invitation_id' => $invitation?->id,
                ]);

                return true;
            }

            $billedEvent?->releaseMessageCredit(Event::CHANNEL_WHATSAPP);

            $error = $response->json('error', []);

            $message->update([
                'status' => WhatsAppMessage::STATUS_FAILED,
                'response' => $response->json(),
                'error' => $error,
                'error_code' => isset($error['code']) ? (string) $error['code'] : null,
                'error_title' => $error['type'] ?? null,
                'error_message' => $error['message'] ?? null,
                'failed_at' => now(),
                'status_updated_at' => now(),
            ]);

            Log::channel('whatsapp')->error('WhatsApp API error', [
                'status' => $response->status(),
                'body' => $response->json(),
                'to' => $phone,
                'template' => $templateName,
                'whatsapp_message_id' => $message->id,
                'invitation_id' => $invitation?->id,
            ]);

            if ($invitation && $messageType === 'invitation') {
                $invitation->update(['send_status' => 'failed']);
            }

            return false;

        } catch (\Throwable $e) {
            if (! $creditSpent) {
                $billedEvent?->releaseMessageCredit(Event::CHANNEL_WHATSAPP);
            }

            $message->update([
                'status' => WhatsAppMessage::STATUS_FAILED,
                'error' => ['message' => $e->getMessage()],
                'error_message' => $e->getMessage(),
                'failed_at' => now(),
                'status_updated_at' => now(),
            ]);

            Log::channel('whatsapp')->error('WhatsApp sending failed: '.$e->getMessage(), [
                'invitation_id' => $invitation?->id,
                'whatsapp_message_id' => $message->id,
                'to' => $phone,
            ]);

            if ($invitation && $messageType === 'invitation') {
                $invitation->update(['send_status' => 'failed']);
            }

            return false;
        }
    }

    /**
     * Meta rejects template parameters containing newlines, tabs or more than
     * four consecutive spaces (error 132018), so normalise them defensively.
     */
    private function sanitizeBodyParameters(array $parameters): array
    {
        return array_map(function (array $parameter) {
            if (($parameter['type'] ?? null) === 'text' && isset($parameter['text'])) {
                $parameter['text'] = $this->sanitizeTemplateText((string) $parameter['text']);
            }

            return $parameter;
        }, $parameters);
    }

    private function sanitizeTemplateText(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\n", "\t"], ' ', $text);
        $text = preg_replace('/ {5,}/', ' ', $text) ?? $text;

        return trim($text);
    }

    private function formatContribution(Guest $guest): string
    {
        $amount = (float) $guest->amount_contributed;

        return trim($this->reminderAmountPrefix.' '.number_format($amount, 0).' TZS');
    }

    private function paymentDetails(?Event $event): string
    {
        $methods = $event?->paymentMethods()
            ->orderBy('id')
            ->get()
            ->map(fn ($method) => "{$method->payment_name}: {$method->payment_number}"
                .($method->account_holder ? " ({$method->account_holder})" : ''));

        $eventPaymentDetails = $methods?->count() > 1
            ? $methods->map(fn ($row, $i) => ($i + 1).") {$row}")->implode(' | ')
            : $methods?->first();

        if ($eventPaymentDetails !== null && $eventPaymentDetails !== '') {
            return $eventPaymentDetails;
        }

        if ($this->reminderPaymentDetails !== '') {
            return $this->reminderPaymentDetails;
        }

        return $event?->description ?? '';
    }

    /**
     * Build individual payment-method strings for multi-slot reminder templates
     * (e.g. {{4}}..{{8}}). Unused slots receive a zero-width blank so Meta Cloud
     * API does not reject empty parameters while WhatsApp renders them blank.
     *
     * @return list<string>
     */
    private function paymentMethodSlots(?Event $event, int $slotCount): array
    {
        $methods = $event?->paymentMethods()
            ->orderBy('id')
            ->take($slotCount)
            ->get()
            ->values()
            ->map(fn ($method, int $i) => ($i + 1).". {$method->payment_name}: {$method->payment_number}"
                .($method->account_holder ? " ({$method->account_holder})" : ''))
            ->all() ?? [];

        if ($methods === []) {
            $fallback = $this->reminderPaymentDetails !== ''
                ? $this->reminderPaymentDetails
                : (string) ($event?->description ?? '');

            if ($fallback !== '') {
                $methods[] = $fallback;
            }
        }

        while (count($methods) < $slotCount) {
            $methods[] = "\u{200B}";
        }

        return array_slice($methods, 0, $slotCount);
    }

    /**
     * Walk the Cloud API webhook envelope:
     * entry[] -> changes[] -> value{ messages[], statuses[], errors[] }
     */
    public function processWebhook(array $payload): void
    {
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? 'messages') !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? [];

                foreach ($value['statuses'] ?? [] as $status) {
                    $this->processStatus($status);
                }

                foreach ($value['messages'] ?? [] as $message) {
                    $this->processMessage($message);
                }

                foreach ($value['errors'] ?? [] as $error) {
                    Log::channel('whatsapp')->error('WhatsApp account-level error', ['error' => $error]);
                }
            }
        }
    }

    /**
     * Delivery receipts: accepted / sent / delivered / read / failed.
     * The full status object is stored so conversation/pricing details are kept.
     */
    private function processStatus(array $status): void
    {
        $messageId = $status['id'] ?? null;
        $state = $status['status'] ?? null;

        if (! $messageId || ! $state) {
            return;
        }

        $message = WhatsAppMessage::where('whatsapp_message_id', $messageId)->first();

        if ($message && $this->shouldApplyStatus($message->status, $state)) {
            $message->applyStatus($state, $status);
        }

        if ($message && $message->message_type !== 'invitation') {
            return;
        }

        $invitation = $message?->invitation
            ?? Invitation::where('whatsapp_message_id', $messageId)->first();

        if (! $invitation) {
            return;
        }

        $sendStatus = match ($state) {
            'sent' => 'sent',
            'delivered' => 'delivered',
            'read' => 'read',
            'failed' => 'failed',
            default => null,
        };

        if ($sendStatus && $this->shouldApplyInvitationStatus($invitation->send_status, $sendStatus)) {
            $invitation->update(['send_status' => $sendStatus]);
        }

        if ($state === 'failed') {
            Log::channel('whatsapp')->error('WhatsApp message failed', [
                'invitation_id' => $invitation->id,
                'whatsapp_message_id' => $message?->id,
                'errors' => $status['errors'] ?? [],
            ]);
        }
    }

    private function shouldApplyInvitationStatus(?string $current, string $incoming): bool
    {
        if ($current === 'failed') {
            return $incoming === 'failed';
        }

        if ($incoming === 'failed') {
            return true;
        }

        $rank = [
            'pending' => 0,
            'sent' => 2,
            'delivered' => 3,
            'read' => 4,
        ];

        return ($rank[$incoming] ?? -1) >= ($rank[$current] ?? -1);
    }

    /**
     * Statuses can arrive out of order. Only move forward, except when a
     * failure arrives it always wins.
     */
    private function shouldApplyStatus(?string $current, string $incoming): bool
    {
        if ($current === WhatsAppMessage::STATUS_FAILED) {
            return $incoming === WhatsAppMessage::STATUS_FAILED;
        }

        if ($incoming === WhatsAppMessage::STATUS_FAILED) {
            return true;
        }

        if (! array_key_exists($incoming, WhatsAppMessage::STATUS_RANK)) {
            return false;
        }

        return WhatsAppMessage::rank($incoming) >= WhatsAppMessage::rank($current);
    }

    private function processMessage(array $message): void
    {
        $type = $message['type'] ?? null;
        $from = $message['from'] ?? null;
        $replies = $this->messageReplyCandidates($message);

        if (empty($replies)) {
            return;
        }

        $invitation = $this->invitationFromRepliedMessage($message, $from)
            ?? $this->invitationFromPayload($replies, $from)
            ?? $this->invitationFromPhone($from);

        if (! $invitation) {
            Log::channel('whatsapp')->info('WhatsApp reply could not be matched to an invitation', [
                'from' => $from,
                'type' => $type,
                'replies' => $replies,
            ]);

            return;
        }

        $action = null;

        foreach ($replies as $reply) {
            $action = $this->resolveReplyAction($reply);

            if ($action) {
                break;
            }
        }

        match ($action) {
            self::REPLY_VIEW => $this->sendInvitationDetailsLink($invitation, (string) $from, $message['id'] ?? null),
            self::REPLY_ATTENDING, self::REPLY_NOT_ATTENDING => $this->recordRsvp($invitation, $action, $from),
            default => Log::channel('whatsapp')->info('WhatsApp reply did not match a known action', [
                'invitation_id' => $invitation->id,
                'from' => $from,
                'type' => $type,
                'replies' => $replies,
            ]),
        };
    }

    private function recordRsvp(Invitation $invitation, string $rsvp, ?string $from): void
    {
        $invitation->markRsvp($rsvp);

        Log::channel('whatsapp')->info('RSVP received', [
            'invitation_id' => $invitation->id,
            'status' => $rsvp,
            'from' => $from,
        ]);
    }

    /**
     * Reply to a "View" tap with the guest's public invitation page. This is a
     * free-form reply inside the 24-hour window the guest opened by tapping,
     * so it is not charged to the event's WhatsApp balance.
     */
    private function sendInvitationDetailsLink(Invitation $invitation, string $to, ?string $incomingMessageId): void
    {
        if ($to === '' || ($incomingMessageId && ! Cache::add('whatsapp:view-reply:'.$incomingMessageId, true, now()->addDay()))) {
            return;
        }

        $invitation->loadMissing(['guest', 'event']);

        $body = "Habari {$invitation->guest->full_name}! 👋\n\n"
            ."Bofya kiungo hiki kuona kadi yako na maelezo kamili ya {$invitation->event->name}:\n"
            .route('invitation.public', $invitation->qr_code_data);

        $this->sendTextMessage($to, $body, $invitation, 'details_link');
    }

    private function sendTextMessage(string $phone, string $body, Invitation $invitation, string $messageType): bool
    {
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone,
            'type' => 'text',
            'text' => ['preview_url' => true, 'body' => $body],
        ];

        $message = WhatsAppMessage::create([
            'event_id' => $invitation->event_id,
            'guest_id' => $invitation->guest_id,
            'invitation_id' => $invitation->id,
            'message_type' => $messageType,
            'to_phone' => $phone,
            'status' => WhatsAppMessage::STATUS_QUEUED,
            'payload' => $payload,
        ]);

        try {
            $response = Http::withToken($this->accessToken)
                ->post("{$this->apiUrl}/{$this->phoneNumberId}/messages", $payload);
        } catch (\Throwable $e) {
            $message->update([
                'status' => WhatsAppMessage::STATUS_FAILED,
                'error' => ['message' => $e->getMessage()],
                'error_message' => $e->getMessage(),
                'failed_at' => now(),
                'status_updated_at' => now(),
            ]);
            Log::channel('whatsapp')->error('WhatsApp text reply failed: '.$e->getMessage(), ['whatsapp_message_id' => $message->id]);

            return false;
        }

        if ($response->successful()) {
            $message->update([
                'whatsapp_message_id' => $response->json('messages.0.id'),
                'status' => WhatsAppMessage::STATUS_ACCEPTED,
                'response' => $response->json(),
                'status_updated_at' => now(),
            ]);

            return true;
        }

        $error = $response->json('error', []);
        $message->update([
            'status' => WhatsAppMessage::STATUS_FAILED,
            'response' => $response->json(),
            'error' => $error,
            'error_code' => isset($error['code']) ? (string) $error['code'] : null,
            'error_title' => $error['type'] ?? null,
            'error_message' => $error['message'] ?? null,
            'failed_at' => now(),
            'status_updated_at' => now(),
        ]);
        Log::channel('whatsapp')->error('WhatsApp text reply rejected', ['body' => $response->json(), 'whatsapp_message_id' => $message->id]);

        return false;
    }

    private function messageReplyCandidates(array $message): array
    {
        $type = $message['type'] ?? null;
        $replies = match ($type) {
            'interactive' => [
                $message['interactive']['button_reply']['id'] ?? null,
                $message['interactive']['button_reply']['title'] ?? null,
                $message['interactive']['list_reply']['id'] ?? null,
                $message['interactive']['list_reply']['title'] ?? null,
            ],
            'button' => [
                $message['button']['payload'] ?? null,
                $message['button']['text'] ?? null,
            ],
            'text' => [$message['text']['body'] ?? null],
            default => [],
        };

        return array_values(array_unique(array_filter(
            $replies,
            fn ($reply) => is_string($reply) && trim($reply) !== ''
        )));
    }

    /**
     * Prefer the invitation id encoded in the button payload
     * (rsvp_yes_{id} / rsvp_no_{id}); otherwise fall back to the sender's
     * phone number, which is delivered in full international format.
     */
    /**
     * A button tap carries context.id, the wamid of the template message it
     * belongs to, which points at exactly one guest invitation.
     */
    private function invitationFromRepliedMessage(array $message, ?string $from): ?Invitation
    {
        $repliedTo = $message['context']['id'] ?? null;

        if (! $repliedTo) {
            return null;
        }

        $sent = WhatsAppMessage::where('whatsapp_message_id', $repliedTo)
            ->whereNotNull('invitation_id')
            ->first();

        return $this->invitationForSender($sent?->invitation_id, $from);
    }

    private function invitationFromPayload(array $replies, ?string $from): ?Invitation
    {
        foreach ($replies as $reply) {
            if (preg_match('/^(?:rsvp_(?:yes|no)|view)_(\d+)$/i', $reply, $matches)
                && $invitation = $this->invitationForSender((int) $matches[1], $from)) {
                return $invitation;
            }
        }

        return null;
    }

    /**
     * Without a payload or context, use the invitation most recently sent to
     * this number, since the same phone can be a guest at several events.
     */
    private function invitationFromPhone(?string $from): ?Invitation
    {
        $phone = substr(preg_replace('/\D/', '', (string) $from), -9);

        if ($phone === '') {
            return null;
        }

        $sent = WhatsAppMessage::where('to_phone', 'like', '%'.$phone)
            ->whereNotNull('invitation_id')
            ->latest('id')
            ->first();

        if ($sent && $invitation = $this->invitationForSender($sent->invitation_id, $from)) {
            return $invitation;
        }

        return Invitation::whereHas('guest', function ($query) use ($phone) {
            $query->whereRaw(
                "REPLACE(REPLACE(REPLACE(REPLACE(phone_number, ' ', ''), '-', ''), '(', ''), ')', '') LIKE ?",
                ['%'.$phone]
            );
        })->latest('id')->first();
    }

    private function invitationForSender(?int $invitationId, ?string $from): ?Invitation
    {
        $invitation = $invitationId ? Invitation::with(['guest', 'event'])->find($invitationId) : null;
        $phone = substr(preg_replace('/\D/', '', (string) $from), -9);
        $guestPhone = substr(preg_replace('/\D/', '', (string) $invitation?->guest?->phone_number), -9);

        // Never act on (or reveal) an invitation that belongs to another number.
        return $invitation && ($phone === '' || $guestPhone === $phone) ? $invitation : null;
    }

    private function resolveReplyAction(string $reply): ?string
    {
        $normalized = strtolower(trim($reply));

        if (preg_match('/^rsvp_(yes|no)(_\d+)?$/', $normalized, $matches)) {
            return $matches[1] === 'yes' ? self::REPLY_ATTENDING : self::REPLY_NOT_ATTENDING;
        }

        if (preg_match('/^view(_\d+)?$/', $normalized)) {
            return self::REPLY_VIEW;
        }

        return match (true) {
            in_array($normalized, ['yes', 'y', 'ndiyo', 'nitakuja', 'nitahudhuria', 'attending', 'confirm'], true) => self::REPLY_ATTENDING,
            in_array($normalized, ['no', 'n', 'hapana', 'sitakuja', 'sitahudhuria', 'not attending', 'decline'], true) => self::REPLY_NOT_ATTENDING,
            in_array($normalized, ['tazama', 'angalia', 'details', 'maelezo'], true) => self::REPLY_VIEW,
            default => null,
        };
    }
}
