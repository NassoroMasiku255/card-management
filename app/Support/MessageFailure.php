<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Turns provider errors into a short reason an event owner can understand.
 */
class MessageFailure
{
    public const UNKNOWN = 'No reason given by the provider';

    /** Meta Cloud API error codes. */
    private const WHATSAPP_REASONS = [
        '0' => 'WhatsApp access token expired',
        '4' => 'Too many messages sent, try again later',
        '10' => 'WhatsApp permission missing',
        '190' => 'WhatsApp access token expired',
        '200' => 'WhatsApp permission missing',
        '368' => 'WhatsApp account restricted',
        '80007' => 'Too many messages sent, try again later',
        '130429' => 'Too many messages sent, try again later',
        '130472' => 'Not delivered by WhatsApp (Meta experiment)',
        '130497' => 'WhatsApp does not allow this country',
        '131000' => 'WhatsApp error, try again',
        '131005' => 'WhatsApp permission missing',
        '131016' => 'WhatsApp is unavailable, try again later',
        '131021' => 'Guest number is the same as the sender number',
        '131026' => 'Number not on WhatsApp or cannot receive this',
        '131030' => 'Number not on the WhatsApp test list',
        '131031' => 'WhatsApp account locked',
        '131042' => 'WhatsApp billing problem',
        '131047' => 'Guest has not replied in the last 24 hours',
        '131048' => 'Too many messages reported as spam',
        '131049' => 'WhatsApp limited marketing messages to this guest',
        '131050' => 'Guest stopped marketing messages',
        '131052' => 'Media could not be downloaded',
        '131053' => 'Card image could not be sent',
        '131056' => 'Too many messages to this guest, try again later',
        '132000' => 'Template placeholders do not match',
        '132001' => 'Template not found or not approved',
        '132005' => 'Template text is too long',
        '132007' => 'Template breaks WhatsApp policy',
        '132012' => 'Template placeholders do not match',
        '132015' => 'Template paused by WhatsApp',
        '132016' => 'Template disabled by WhatsApp',
        '133010' => 'Sender number not registered on WhatsApp',
    ];

    public static function whatsapp(?string $code, ?string ...$messages): string
    {
        return self::WHATSAPP_REASONS[(string) $code] ?? self::shorten(...$messages);
    }

    public static function shorten(?string ...$messages): string
    {
        $message = collect($messages)
            ->map(fn (?string $text) => Str::squish(strip_tags((string) $text)))
            ->first(fn (string $text) => $text !== '');

        if ($message === null) {
            return self::UNKNOWN;
        }

        if (str_starts_with($message, 'cURL error')) {
            return 'Could not reach the message provider';
        }

        return Str::limit($message, 80);
    }
}
