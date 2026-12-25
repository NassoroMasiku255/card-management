<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SmsTemplate extends Model
{
    public const TYPE_REMINDER = 'reminder';

    public const TYPE_INVITATION = 'invitation';

    public const TYPE_EVENT_THANK_YOU = 'event_thank_you';

    public const TYPE_CUSTOM = 'custom';

    public const TYPES = [
        self::TYPE_REMINDER => 'Reminder',
        self::TYPE_INVITATION => 'Invitation',
        self::TYPE_EVENT_THANK_YOU => 'Post-event thank-you',
        self::TYPE_CUSTOM => 'Custom / General',
    ];

    protected $fillable = [
        'name',
        'label',
        'message_type',
        'body',
        'is_default',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->message_type] ?? ucfirst(str_replace('_', ' ', (string) $this->message_type));
    }

    /**
     * Supported template placeholders with human-readable hints.
     */
    public static function placeholders(): array
    {
        return [
            '{guest_name}' => 'Guest full name',
            '{event_name}' => 'Event title',
            '{event_date}' => 'Event date (DD/MM/YYYY)',
            '{event_time}' => 'Event start time',
            '{location}' => 'Hall & event location',
            '{amount}' => 'Guest pledged amount (formatted TZS)',
            '{paid_amount}' => 'Guest amount paid so far',
            '{balance}' => 'Guest remaining pledge balance',
            '{payment_details}' => 'Event payment accounts list',
            '{payment_section}' => 'Formatted payment accounts block',
            '{guest_id}' => 'Guest unique ID',
            '{invitation_link}' => 'Public invitation & RSVP link',
        ];
    }

    /**
     * Resolve an explicit template by ID or the default active template for a message type.
     */
    public static function resolveFor(string $messageType, ?int $templateId = null): ?self
    {
        if ($templateId) {
            $selected = static::where('id', $templateId)->where('is_active', true)->first();
            if ($selected) {
                return $selected;
            }
        }

        return static::where('message_type', $messageType)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();
    }

    /**
     * Render this template's body with guest, event, and invitation data.
     */
    public function render(Guest $guest, Event $event, ?Invitation $invitation = null): string
    {
        return strtr($this->body, self::replacementsFor($guest, $event, $invitation));
    }

    public static function replacementsFor(Guest $guest, Event $event, ?Invitation $invitation = null): array
    {
        $date = $event->event_date?->format('d/m/Y') ?? '';
        $time = $event->event_time ?: '';
        $amount = number_format((float) $guest->amount_contributed, 0);
        $paidAmount = number_format((float) $guest->paid_amount, 0);
        $balance = number_format(max(0, (float) $guest->amount_contributed - (float) $guest->paid_amount), 0);

        $location = collect([$event->hall, $event->location, 'Dar es Salaam'])
            ->filter()
            ->unique(fn ($value) => mb_strtolower(trim((string) $value)))
            ->implode(', ');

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
        $link = $invitation ? route('invitation.public', $invitation->qr_code_data) : '';

        return [
            '{guest_name}' => (string) $guest->full_name,
            '{event_name}' => (string) $event->name,
            '{event_date}' => $date,
            '{event_time}' => $time,
            '{location}' => $location,
            '{amount}' => $amount,
            '{paid_amount}' => $paidAmount,
            '{balance}' => $balance,
            '{payment_details}' => $paymentDetails,
            '{payment_section}' => $paymentSection,
            '{guest_id}' => (string) $guest->unique_id,
            '{invitation_link}' => $link,
        ];
    }
}
