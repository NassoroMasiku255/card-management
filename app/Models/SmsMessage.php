<?php

namespace App\Models;

use App\Support\MessageFailure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SmsMessage extends Model
{
    public const STATUS_SENT = 'sent';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'event_id', 'guest_id', 'invitation_id', 'sms_template_id', 'template_name',
        'message_type', 'to_phone',
        'from_name', 'text', 'reference', 'provider_message_id', 'status',
        'response', 'error_message', 'status_updated_at', 'sent_at',
        'delivered_at', 'failed_at',
    ];

    protected $casts = [
        'response' => 'array',
        'status_updated_at' => 'datetime',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(SmsTemplate::class, 'sms_template_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return ucfirst((string) $this->status);
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'sent', 'delivered' => 'bg-green-100 text-green-700',
            'failed' => 'bg-red-100 text-red-700',
            default => 'bg-surface-100 text-surface-600',
        };
    }

    public function getSimpleStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'sent' => 'Sent',
            'delivered' => 'Delivered',
            'read' => 'Read',
            'failed' => 'Failed',
            default => 'Pending',
        };
    }

    public function getSimpleStatusBadgeClassAttribute(): string
    {
        return match ($this->simple_status_label) {
            'Sent' => 'bg-green-100 text-green-700',
            'Delivered' => 'bg-emerald-100 text-emerald-700',
            'Read' => 'bg-teal-100 text-teal-700',
            'Failed' => 'bg-red-100 text-red-700',
            default => 'bg-amber-100 text-amber-700',
        };
    }

    public function getFailureReasonAttribute(): ?string
    {
        return $this->status === self::STATUS_FAILED ? MessageFailure::shorten($this->error_message) : null;
    }

    /**
     * Save a final delivery report. Reports can be repeated or arrive out of
     * order, so a delivered message never goes back to failed.
     */
    public function applyDeliveryStatus(string $status, ?string $error = null, ?string $deliveredAt = null): bool
    {
        return DB::transaction(function () use ($status, $error, $deliveredAt) {
            $current = static::whereKey($this->getKey())->lockForUpdate()->value('status');

            if ($current === $status || $current === self::STATUS_DELIVERED) {
                return false;
            }

            $this->update($status === self::STATUS_DELIVERED ? [
                'status' => $status,
                'error_message' => null,
                'delivered_at' => rescue(fn () => $deliveredAt ? Carbon::parse($deliveredAt)->setTimezone(config('app.timezone')) : null, report: false) ?? now(),
                'failed_at' => null,
                'status_updated_at' => now(),
            ] : [
                'status' => $status,
                'error_message' => $error ?? MessageFailure::UNKNOWN,
                'failed_at' => now(),
                'status_updated_at' => now(),
            ]);

            return true;
        });
    }
}
