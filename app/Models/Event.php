<?php

namespace App\Models;

use App\Support\Uploads;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Event extends Model
{
    public const DEFAULT_SINGLE_CARD_MINIMUM = 70000;

    public const DEFAULT_DOUBLE_CARD_MINIMUM = 100000;

    public const AUTO_CLOSE_AFTER_DAYS = 5;

    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const CHANNEL_SMS = 'sms';

    public const MESSAGE_CHANNELS = [
        self::CHANNEL_WHATSAPP => 'WhatsApp',
        self::CHANNEL_SMS => 'SMS',
    ];

    /** Columns on the event_user table that grant sending per message type. */
    public const SEND_PERMISSION_COLUMNS = [
        self::CHANNEL_WHATSAPP => 'can_send_whatsapp',
        self::CHANNEL_SMS => 'can_send_sms',
    ];

    protected $fillable = [
        'user_id', 'name', 'slug', 'event_date', 'event_time', 'location',
        'hall', 'description', 'card_template', 'card_background_color',
        'card_text_color', 'card_accent_color', 'single_card_min_amount',
        'double_card_min_amount', 'payment_thank_you_enabled', 'estimated_guests',
        'cover_image', 'card_template_path', 'single_card_template_path', 'double_card_template_path',
        'stamp_guest_name', 'status', 'contact_1_name', 'contact_1_phone',
        'contact_2_name', 'contact_2_phone',
    ];

    protected $casts = [
        'event_date' => 'date',
        'single_card_min_amount' => 'decimal:2',
        'double_card_min_amount' => 'decimal:2',
        'payment_thank_you_enabled' => 'boolean',
        'stamp_guest_name' => 'boolean',
        'estimated_guests' => 'integer',
        'whatsapp_balance' => 'integer',
        'sms_balance' => 'integer',
    ];

    /** @return list<array{name: string, phone: string, tel: string, whatsapp: string}> */
    public function contactPersons(): array
    {
        $contacts = [];

        foreach ([1, 2] as $n) {
            $phone = trim((string) $this->{"contact_{$n}_phone"});
            $digits = preg_replace('/[^0-9]/', '', $phone);

            if ($digits === '') {
                continue;
            }

            $international = match (true) {
                str_starts_with($digits, '0') => '255'.substr($digits, 1),
                str_starts_with($digits, '255') || str_starts_with($phone, '+') => $digits,
                default => '255'.$digits,
            };

            $contacts[] = [
                'name' => trim((string) $this->{"contact_{$n}_name"}) ?: 'Contact person',
                'phone' => $phone,
                'tel' => '+'.$international,
                'whatsapp' => 'https://wa.me/'.$international,
            ];
        }

        return $contacts;
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($event) {
            if (empty($event->slug)) {
                $event->slug = Str::slug($event->name).'-'.Str::random(6);
            }
        });

        static::created(function ($event) {
            if ($event->user_id) {
                // The creator can send WhatsApp and SMS on their own event
                // straight away; an administrator can change this later.
                $event->users()->syncWithoutDetaching([
                    $event->user_id => ['can_send_whatsapp' => true, 'can_send_sms' => true],
                ]);
            }
        });

        static::updated(function ($event) {
            if ($event->wasChanged('user_id') && $event->user_id) {
                $event->users()->syncWithoutDetaching([$event->user_id]);
            }
        });
    }

    public function getCoverImageUrlAttribute(): ?string
    {
        return Uploads::url($this->cover_image);
    }

    public function resolvedCardTemplatePath(): ?string
    {
        return $this->card_template_path
            ?: $this->single_card_template_path
            ?: $this->double_card_template_path;
    }

    public function getCardTemplateUrlAttribute(): ?string
    {
        return Uploads::url($this->resolvedCardTemplatePath());
    }

    public function getSingleCardTemplateUrlAttribute(): ?string
    {
        return Uploads::url($this->single_card_template_path);
    }

    public function getDoubleCardTemplateUrlAttribute(): ?string
    {
        return Uploads::url($this->double_card_template_path);
    }

    public function cardTemplatePathFor(string $type): ?string
    {
        return $this->resolvedCardTemplatePath();
    }

    public function hasCardTemplates(): bool
    {
        return (bool) $this->resolvedCardTemplatePath();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['can_send_whatsapp', 'can_send_sms'])
            ->withTimestamps();
    }

    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    public function paymentMethods(): HasMany
    {
        return $this->hasMany(EventPaymentMethod::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function whatsappMessages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class);
    }

    public function guestPayments(): HasMany
    {
        return $this->hasMany(GuestPayment::class);
    }

    public function budgetItems(): HasMany
    {
        return $this->hasMany(EventBudgetItem::class);
    }

    public function messageCredits(): HasMany
    {
        return $this->hasMany(EventMessageCredit::class);
    }

    public function messageBalance(string $channel): int
    {
        return (int) $this->getAttribute($this->messageBalanceColumn($channel));
    }

    public function hasMessageBalance(string $channel): bool
    {
        return $this->messageBalance($channel) > 0;
    }

    /**
     * Take one message from the balance before sending. Returns false when
     * the balance is already zero, so concurrent sends can never overspend.
     */
    public function reserveMessageCredit(string $channel): bool
    {
        $column = $this->messageBalanceColumn($channel);

        $reserved = static::whereKey($this->getKey())
            ->where($column, '>', 0)
            ->decrement($column) > 0;

        $this->refreshMessageBalance($column);

        return $reserved;
    }

    /**
     * Give a reserved message back when the provider did not accept it.
     */
    public function releaseMessageCredit(string $channel): void
    {
        $column = $this->messageBalanceColumn($channel);

        static::whereKey($this->getKey())->increment($column);

        $this->refreshMessageBalance($column);
    }

    public function recordMessageUsage(string $channel, string $messageType, ?int $userId = null): EventMessageCredit
    {
        return $this->messageCredits()->create([
            'user_id' => $userId,
            'channel' => $channel,
            'type' => EventMessageCredit::TYPE_USAGE,
            'amount' => -1,
            'balance_after' => $this->messageBalance($channel),
            'message_type' => $messageType,
        ]);
    }

    /**
     * Manual top-up (positive amount) or correction (negative amount).
     * A correction never takes the balance below zero.
     */
    public function adjustMessageBalance(string $channel, int $amount, ?int $userId = null, ?string $note = null): EventMessageCredit
    {
        $column = $this->messageBalanceColumn($channel);

        return DB::transaction(function () use ($channel, $column, $amount, $userId, $note) {
            $current = (int) static::whereKey($this->getKey())->lockForUpdate()->value($column);
            $newBalance = max(0, $current + $amount);

            static::whereKey($this->getKey())->update([$column => $newBalance]);
            $this->refreshMessageBalance($column);

            return $this->messageCredits()->create([
                'user_id' => $userId,
                'channel' => $channel,
                'type' => $amount >= 0 ? EventMessageCredit::TYPE_TOPUP : EventMessageCredit::TYPE_ADJUSTMENT,
                'amount' => $newBalance - $current,
                'balance_after' => $newBalance,
                'note' => $note,
            ]);
        });
    }

    private function messageBalanceColumn(string $channel): string
    {
        return match ($channel) {
            self::CHANNEL_WHATSAPP => 'whatsapp_balance',
            self::CHANNEL_SMS => 'sms_balance',
            default => throw new \InvalidArgumentException("Unknown message channel [{$channel}]."),
        };
    }

    private function refreshMessageBalance(string $column): void
    {
        $this->setAttribute($column, (int) static::whereKey($this->getKey())->value($column));
        $this->syncOriginalAttribute($column);
    }

    public function getEventTimeAttribute($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('H:i');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    public function getAttendingCountAttribute(): int
    {
        return $this->invitations()->where('rsvp_status', 'attending')->count();
    }

    public function getNotAttendingCountAttribute(): int
    {
        return $this->invitations()->where('rsvp_status', 'not_attending')->count();
    }

    public function getPendingRsvpCountAttribute(): int
    {
        return $this->invitations()->where('rsvp_status', 'pending')->count();
    }

    public function getCheckedInCountAttribute(): int
    {
        return $this->invitations()->where('attendance_status', 'attended')->count();
    }

    public function getSentInvitationsCountAttribute(): int
    {
        return $this->invitations()->whereIn('send_status', ['sent', 'delivered', 'read'])->count();
    }

    public function getTotalGuestsAttribute(): int
    {
        return $this->guests()->count();
    }

    public function getSingleCardMinimumAttribute(): float
    {
        $amount = (float) ($this->single_card_min_amount ?? 0);

        return $amount > 0 ? $amount : self::DEFAULT_SINGLE_CARD_MINIMUM;
    }

    public function getDoubleCardMinimumAttribute(): float
    {
        $amount = (float) ($this->double_card_min_amount ?? 0);

        return $amount > 0 ? $amount : self::DEFAULT_DOUBLE_CARD_MINIMUM;
    }

    public function cardTypeForAmount(float $amount): string
    {
        return $amount >= $this->double_card_minimum ? 'double' : 'single';
    }

    public function paidAmountQualifiesForInvitation(float $paidAmount): bool
    {
        return $paidAmount > 0 && $paidAmount >= $this->single_card_minimum;
    }

    public function guestQualifiesForInvitation(Guest $guest): bool
    {
        return (bool) $guest->invitation_eligible_override
            || $this->paidAmountQualifiesForInvitation((float) $guest->paid_amount);
    }

    public function applyInvitationEligibilityFilter($query): void
    {
        $minimum = $this->single_card_minimum;

        $query->where(function ($eligible) use ($minimum) {
            $eligible->where('invitation_eligible_override', true)
                ->orWhere(function ($paid) use ($minimum) {
                    $paid->where('paid_amount', '>', 0)
                        ->where('paid_amount', '>=', $minimum);
                });
        });
    }

    /**
     * Automatically mark events whose date passed by more than AUTO_CLOSE_AFTER_DAYS days as closed (completed).
     */
    public static function autoCloseExpired(): int
    {
        $cutoff = now()->startOfDay()->subDays(self::AUTO_CLOSE_AFTER_DAYS)->toDateString();

        $expiredEvents = static::query()
            ->whereIn('status', ['active', 'draft'])
            ->whereDate('event_date', '<', $cutoff)
            ->get(['id', 'name', 'event_date', 'status']);

        if ($expiredEvents->isEmpty()) {
            return 0;
        }

        $ids = $expiredEvents->pluck('id')->all();
        static::query()->whereIn('id', $ids)->update(['status' => 'completed']);

        $now = now();
        $logs = $expiredEvents->map(fn (self $event) => [
            'event_id' => $event->id,
            'user_id' => null,
            'action' => 'event_auto_closed',
            'description' => "Event '{$event->name}' was automatically closed because its event date passed by more than ".self::AUTO_CLOSE_AFTER_DAYS.' days.',
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        ActivityLog::insert($logs);

        return count($ids);
    }

    public function isActiveUpcoming(): bool
    {
        return $this->status === 'active'
            && $this->event_date !== null
            && $this->event_date->copy()->startOfDay()->greaterThanOrEqualTo(now()->startOfDay());
    }

    public function isRecentlyPassed(): bool
    {
        return $this->status === 'active'
            && $this->event_date !== null
            && $this->event_date->copy()->startOfDay()->lt(now()->startOfDay());
    }

    public function daysUntilAutoClose(): ?int
    {
        if (! $this->isRecentlyPassed()) {
            return null;
        }

        $daysPassed = (int) $this->event_date->copy()->startOfDay()->diffInDays(now()->startOfDay());

        return max(1, (self::AUTO_CLOSE_AFTER_DAYS + 1) - $daysPassed);
    }
}
