<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * SwalaSMS sends the HMAC-SHA256 of the raw JSON body, keyed with the
 * endpoint's signing secret, in the X-SwalaSMS-Signature header.
 */
class VerifySwalaSmsWebhookSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.swalasms.webhook_secret');

        if ($secret === '') {
            Log::error('SMS webhook rejected: SWALASMS_WEBHOOK_SECRET is not configured.');

            return response()->json(['message' => 'Webhook is not configured'], 503);
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);

        if (! hash_equals($expected, (string) $request->header('X-SwalaSMS-Signature'))) {
            Log::warning('SMS webhook rejected: missing or wrong signature.');

            return response()->json(['message' => 'Invalid signature'], 401);
        }

        return $next($request);
    }
}
