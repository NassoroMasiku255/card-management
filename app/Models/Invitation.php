<?php

namespace App\Models;

use App\Support\Uploads;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invitation extends Model
{
    protected $fillable = [
        'event_id', 'guest_id', 'qr_code_data', 'qr_code_path', 'card_image_path', 'card_original_path', 'card_stamped_type', 'card_type_override',
        'send_status', 'sent_at', 'rsvp_status', 'rsvp_responded_at',
        'attendance_status', 'checked_in_at', 'whatsapp_message_id',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'rsvp_responded_at' => 'datetime',
        'checked_in_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function whatsappMessages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class);
    }

    public function latestWhatsAppMessage(): HasOne
    {
        return $this->hasOne(WhatsAppMessage::class)->latestOfMany('id');
    }

    public function latestInvitationMessage(): HasOne
    {
        return $this->hasOne(WhatsAppMessage::class)->ofMany(
            ['id' => 'max'],
            fn ($query) => $query->where('message_type', 'invitation')
        );
    }

    public function latestSmsMessage(): HasOne
    {
        return $this->hasOne(SmsMessage::class)->latestOfMany('id');
    }

    public const CARD_TYPES = ['single', 'double'];

    /** Card type printed on the card: the manual choice if set, otherwise by paid amount. */
    public function cardType(): string
    {
        if (in_array($this->card_type_override, self::CARD_TYPES, true)) {
            return $this->card_type_override;
        }

        $this->loadMissing(['guest', 'event']);

        return $this->event->cardTypeForAmount((float) $this->guest->paid_amount);
    }

    public function getCardImageUrlAttribute(): ?string
    {
        return Uploads::url($this->card_image_path);
    }

    public function markAsSent(?string $messageId = null): void
    {
        $this->update([
            'send_status' => 'sent',
            'sent_at' => now(),
            'whatsapp_message_id' => $messageId,
        ]);
    }

    public function markRsvp(string $status): void
    {
        $this->update([
            'rsvp_status' => $status,
            'rsvp_responded_at' => now(),
        ]);
    }

    public function markAttended(): void
    {
        $this->update([
            'attendance_status' => 'attended',
            'checked_in_at' => now(),
        ]);
    }
}
