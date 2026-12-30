<?php

namespace App\Http\Controllers;

use App\Models\SmsMessage;
use App\Models\WebhookLog;
use App\Support\MessageFailure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Receives SwalaSMS delivery reports (sms.delivered / sms.failed).
 *
 * SwalaSMS disables an endpoint after 10 failed calls in a row, so events we
 * cannot use are logged and still acknowledged with a 200.
 */
class SwalaSmsWebhookController extends Controller
{
    private const EVENT_STATUSES = [
        'sms.delivered' => SmsMessage::STATUS_DELIVERED,
        'sms.failed' => SmsMessage::STATUS_FAILED,
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->json()->all();
        $event = $this->text($payload['event'] ?? null);
        $messageId = $this->text($payload['message_id'] ?? null);
        $status = self::EVENT_STATUSES[$event] ?? null;

        $message = $status && $messageId
            ? SmsMessage::where('provider_message_id', $messageId)->first()
            : null;

        $error = $status === SmsMessage::STATUS_FAILED ? $this->text($payload['error'] ?? null) : null;

        $log = WebhookLog::create([
            'event_id' => $message?->event_id,
            'guest_id' => $message?->guest_id,
            'direction' => 'incoming',
            'method' => 'POST',
            'event_type' => $status ? 'sms_status' : 'ignored',
            'whatsapp_message_id' => $messageId,
            'source_phone' => $message?->to_phone ?? (ltrim((string) $this->text($payload['to'] ?? null), '+') ?: null),
            'summary' => match (true) {
                $status === null => 'Ignored SMS webhook: '.($event ?? 'unknown event'),
                $message === null => "SMS {$status}, but no message has this ID",
                $status === SmsMessage::STATUS_FAILED => 'SMS failed: '.MessageFailure::shorten($error),
                default => 'SMS delivered',
            },
            'headers' => $request->headers->all(),
            'payload' => $payload,
            'status_code' => '200',
            'processed' => false,
        ]);

        if (! $message) {
            return response()->json(['status' => 'ignored']);
        }

        try {
            $message->applyDeliveryStatus($status, $error, $this->text($payload['delivered_at'] ?? null));
            $log->update(['processed' => true]);
        } catch (\Throwable $exception) {
            Log::error('SMS webhook processing failed: '.$exception->getMessage(), ['exception' => $exception]);
            $log->update(['error' => $exception->getMessage(), 'status_code' => '500']);

            return response()->json(['status' => 'error'], 500);
        }

        return response()->json(['status' => 'received']);
    }

    private function text(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['message'] ?? $value['reason'] ?? json_encode($value);
        }

        return is_scalar($value) && trim((string) $value) !== '' ? mb_substr(trim((string) $value), 0, 255) : null;
    }
}
