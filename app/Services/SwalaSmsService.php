<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\SmsMessage;
use App\Models\SmsTemplate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SwalaSmsService
{
    public function send(Guest $guest, Event $event, string $messageType, ?Invitation $invitation = null, ?SmsTemplate $template = null): SmsMessage
    {
        $resolvedTemplate = $template ?? SmsTemplate::resolveFor($messageType);
        $rawText = $resolvedTemplate
            ? $resolvedTemplate->render($guest, $event, $invitation)
            : $this->messageText($guest, $event, $messageType, $invitation);

        $reference = (string) Str::uuid();
        $message = SmsMessage::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'invitation_id' => $invitation?->id,
            'sms_template_id' => $resolvedTemplate?->id,
            'template_name' => $resolvedTemplate?->label ?? $resolvedTemplate?->name,
            'message_type' => $messageType,
            'to_phone' => $guest->formatted_phone,
            'from_name' => (string) config('services.swalasms.sender_id'),
            'text' => $this->plainSmsText($rawText),
            'reference' => $reference,
            'status' => 'queued',
        ]);

        $token = (string) config('services.swalasms.token');
        $senderId = (string) config('services.swalasms.sender_id');

        if ($token === '' || $senderId === '' || $message->to_phone === '') {
            return $this->markFailed($message, 'SwalaSMS credentials, sender ID or guest phone number are missing.');
        }

        // Every SMS is paid for from the event's SMS balance. The credit is
        // reserved up front and given back if SwalaSMS does not accept it.
        if (! $event->reserveMessageCredit(Event::CHANNEL_SMS)) {
            return $this->markFailed($message, 'This event has no SMS balance left. Add SMS balance to send messages.');
        }

        try {
            $response = Http::withToken($token)
                ->withHeaders(['Idempotency-Key' => $reference])
                ->acceptJson()
                ->asJson()
                ->timeout(30)
                ->post(config('services.swalasms.api_url'), [
                    'sender_id' => $senderId,
                    'recipient' => '+'.$message->to_phone,
                    'message' => $message->text,
                ]);

            $body = $response->json();

            if (! $response->successful() || data_get($body, 'success') === false) {
                $event->releaseMessageCredit(Event::CHANNEL_SMS);

                $error = data_get($body, 'message')
                    ?? data_get($body, 'error')
                    ?? ($response->body() ?: 'SwalaSMS rejected the message.');

                $message->update([
                    'status' => 'failed',
                    'response' => is_array($body) ? $body : ['body' => $response->body()],
                    'error_message' => is_scalar($error) ? (string) $error : json_encode($error),
                    'failed_at' => now(),
                    'status_updated_at' => now(),
                ]);

                return $message->refresh();
            }

            $message->update([
                'provider_message_id' => data_get($body, 'data.uid')
                    ?? data_get($body, 'request_uid'),
                'status' => 'sent',
                'response' => is_array($body) ? $body : ['body' => $response->body()],
                'status_updated_at' => now(),
                'sent_at' => now(),
            ]);

            $event->recordMessageUsage(Event::CHANNEL_SMS, $messageType, Auth::id());
        } catch (ConnectionException $exception) {
            $event->releaseMessageCredit(Event::CHANNEL_SMS);

            return $this->markFailed($message, $exception->getMessage());
        }

        return $message->refresh();
    }

    /**
     * Ask SwalaSMS for the current status of a sent message.
     * Returns whether it changed, or null when the check itself was refused.
     */
    public function refreshStatus(SmsMessage $message): ?bool
    {
        try {
            $response = Http::withToken((string) config('services.swalasms.token'))
                ->acceptJson()
                ->timeout(15)
                ->get(rtrim((string) config('services.swalasms.api_url'), '/').'/'.rawurlencode($message->provider_message_id));
        } catch (ConnectionException) {
            return null;
        }

        if (in_array($response->status(), [404, 422], true)) {
            return false;
        }

        if (! $response->successful()) {
            return null;
        }

        $status = $response->json('data.status');

        if (! in_array($status, [SmsMessage::STATUS_DELIVERED, SmsMessage::STATUS_FAILED], true)) {
            return false;
        }

        return $message->applyDeliveryStatus(
            $status,
            is_string($reason = $response->json('data.failure_reason')) ? $reason : null,
            is_string($deliveredAt = $response->json('data.delivered_at')) ? $deliveredAt : null,
        );
    }

    private function messageText(Guest $guest, Event $event, string $messageType, ?Invitation $invitation): string
    {
        if ($messageType === 'event_thank_you') {
            return "ASANTE KWA KUWA SEHEMU YA TUKIO LETU MAALUM!\n\n"
                ."Mpendwa {$guest->full_name},\n\n"
                ."Kwa niaba ya timu ya {$event->name}, tunapenda kukushukuru kwa dhati kwa kuwa sehemu ya tukio hili maalum. "
                ."Uwepo wako, msaada, na ushiriki wako umefanya tukio hili kuwa la kukumbukwa, na tunakuthamini sana.\n\n"
                ."Tunatumaini ulifurahia na kujenga kumbukumbu nzuri. "
                ."Iwapo wewe, familia yako, au marafiki zako mtahitaji huduma zetu siku zijazo, tutafurahi kuwasaidia.\n\n"
                ."Wasiliana Nasi:\n+255750960863\n+255679038385";
        }

        if ($messageType === 'reminder') {
            $date = $event->event_date?->format('d/m/Y') ?? '';
            $amount = number_format((float) $guest->amount_contributed, 0);
            $paymentDetails = $event->paymentMethods()
                ->orderBy('id')
                ->get()
                ->values()
                ->map(fn ($method, int $i) => ($i + 1).". {$method->payment_name}: {$method->payment_number}"
                    .($method->account_holder ? " ({$method->account_holder})" : ''))
                ->implode("\n");

            if ($paymentDetails === '') {
                $paymentNumber = (string) config('services.swalasms.reminder_payment_number');
                $paymentName = (string) config('services.swalasms.reminder_payment_name');
                $paymentDetails = trim($paymentName.': '.$paymentNumber, ': ');
            }

            $paymentSection = $paymentDetails !== '' ? "\n\nNamba za malipo:\n\n{$paymentDetails}\n\n" : "\n\n";

            return "Habari {$guest->full_name}, tunakushukuru kwa ahadi yako ya TZS {$amount} kwa ajili ya {$event->name}.\nTunakukumbusha kwa upole kutuma mchango wako kabla ya tarehe {$date}.{$paymentSection}Mungu akubariki sana.";
        }

        $date = $event->event_date?->format('d/m/Y') ?? '';
        $time = $event->event_time ?: '';
        $location = collect([$event->hall, $event->location, 'Dar es Salaam'])
            ->filter()
            ->unique(fn ($value) => mb_strtolower(trim((string) $value)))
            ->implode(', ');
        $link = $invitation ? route('invitation.public', $invitation->qr_code_data) : '';

        return "Ndugu/Rafiki {$guest->full_name}, Salamu nyingi kutoka kwetu! Kwa neema ya Mungu, tunakualika katika {$event->name} tarehe {$date}, {$location}, saa {$time}. Tunakualika kwa upendo kuungana nasi katika siku hii maalum. Uwepo wako utaongeza furaha yetu. Namba ya mualika: {$guest->unique_id}. Ona muliko wako: {$link}";
    }

    /**
     * Networks allow at most 5 SMS parts. One emoji or other non-GSM character
     * switches the whole message to Unicode (67 instead of 153 characters per
     * part), so keep the text to the GSM-7 alphabet.
     */
    private function plainSmsText(string $text): string
    {
        $text = strtr($text, [
            '‘' => "'", '’' => "'", '‚' => "'", '“' => '"', '”' => '"', '„' => '"',
            '–' => '-', '—' => '-', '…' => '...', "\u{00A0}" => ' ', '•' => '-',
        ]);

        $gsm = '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,\-.\/0-9:;<=>?¡A-ZÄÖÑÜ§¿a-zäöñüà^{}\\\[~\]|€';
        $text = preg_replace('/[^'.$gsm.']/u', '', $text);

        return trim(preg_replace('/[ ]{2,}/', ' ', $text));
    }

    private function markFailed(SmsMessage $message, string $error): SmsMessage
    {
        $message->update([
            'status' => 'failed',
            'error_message' => $error,
            'failed_at' => now(),
            'status_updated_at' => now(),
        ]);

        return $message->refresh();
    }
}