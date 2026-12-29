<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone_number',
        'password',
        'terms_accepted_at',
        'accepted_policy_version',
        'is_admin',
        'can_send_whatsapp',
    ];

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->phone_number !== null) {
                $user->phone_number = self::normalizePhone($user->phone_number);
            }

            if ($user->email !== null) {
                $trimmedEmail = trim($user->email);
                $user->email = $trimmedEmail === '' ? null : mb_strtolower($trimmedEmail);
            }
        });
    }

    public static function normalizePhone(?string $phone): ?string
    {
        $trimmed = trim((string) $phone);
        if ($trimmed === '') {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $trimmed);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00255') && strlen($digits) >= 14) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, '2550') && strlen($digits) === 13) {
            return '255'.substr($digits, 4);
        }

        if (str_starts_with($digits, '0') && strlen($digits) >= 9) {
            return '255'.substr($digits, 1);
        }

        if (strlen($digits) === 9 && (str_starts_with($digits, '7') || str_starts_with($digits, '6'))) {
            return '255'.$digits;
        }

        return $digits;
    }

    public static function findForLogin(string $identifier): ?self
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        if (str_contains($identifier, '@')) {
            return self::whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)])->first();
        }

        $normalized = self::normalizePhone($identifier);

        return self::where(function ($query) use ($identifier, $normalized) {
            if ($normalized) {
                $query->where('phone_number', $normalized);
            }
            $query->orWhere('phone_number', $identifier);
        })->first();
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'terms_accepted_at' => 'datetime',
            'is_admin' => 'boolean',
            'can_send_whatsapp' => 'boolean',
        ];
    }

    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class)
            ->withPivot(['can_send_whatsapp', 'can_send_sms'])
            ->withTimestamps();
    }

    public function ownedEvents(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function canManageEvent(Event $event): bool
    {
        return $this->isAdmin()
            || $event->user_id === $this->id
            || $event->users()->whereKey($this->id)->exists();
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    public function canOverrideInvitationEligibility(Event $event): bool
    {
        return $this->isAdmin() || $event->user_id === $this->id;
    }

    /**
     * Sending is granted per event and per message type (WhatsApp or SMS).
     * Administrators can always send.
     */
    public function canSendOnEvent(Event $event, string $channel): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->events()
            ->whereKey($event->getKey())
            ->wherePivot(Event::SEND_PERMISSION_COLUMNS[$channel], true)
            ->exists();
    }
}
