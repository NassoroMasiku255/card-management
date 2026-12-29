<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MobileAuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'nullable|string|max:255|required_without_all:phone_number,login',
            'phone_number' => 'nullable|string|max:30|required_without_all:email,login',
            'login' => 'nullable|string|max:255|required_without_all:email,phone_number',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $identifier = (string) ($credentials['login'] ?? $credentials['email'] ?? $credentials['phone_number'] ?? '');
        $errorKey = isset($credentials['login']) ? 'login' : (isset($credentials['phone_number']) && ! isset($credentials['email']) ? 'phone_number' : 'email');

        $user = User::findForLogin($identifier);

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                $errorKey => 'The email/phone number or password is incorrect.',
            ]);
        }

        $token = $user->createToken($credentials['device_name'] ?? 'nialike-app', ['*'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    public function register(Request $request)
    {
        $normalizedPhone = User::normalizePhone($request->input('phone_number'));
        $request->merge([
            'phone_number' => $normalizedPhone ?: trim((string) $request->input('phone_number')),
            'email' => $request->filled('email') ? mb_strtolower(trim((string) $request->input('email'))) : null,
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone_number' => ['required', 'string', 'max:20', 'regex:/^255\d{9}$/', 'unique:users,phone_number'],
            'email' => 'nullable|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'accepted_terms' => 'accepted',
            'device_name' => 'nullable|string|max:100',
        ], [
            'phone_number.regex' => 'Enter a valid Tanzanian phone number (e.g. 0712345678 or +255712345678).',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'phone_number' => $validated['phone_number'],
            'email' => $validated['email'] ?? null,
            'password' => $validated['password'],
            'terms_accepted_at' => now(),
            'accepted_policy_version' => '2026-12-29',
        ]);

        $token = $user->createToken($validated['device_name'] ?? 'nialike-mobile', ['*'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $this->userPayload($user),
        ], 201);
    }

    public function me(Request $request)
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    public function deleteAccount(Request $request, AccountDeletionService $deletionService)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',
        ]);

        $deletionService->delete($request->user(), $validated['current_password']);

        return response()->json(['message' => 'Your NiaLike account and owned event data have been deleted.']);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $normalizedPhone = $request->filled('phone_number')
            ? User::normalizePhone($request->input('phone_number'))
            : null;

        $request->merge([
            'phone_number' => $request->filled('phone_number') ? ($normalizedPhone ?: trim((string) $request->input('phone_number'))) : null,
            'email' => $request->filled('email') ? mb_strtolower(trim((string) $request->input('email'))) : null,
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone_number' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^255\d{9}$/',
                Rule::unique('users', 'phone_number')->ignore($user->id),
            ],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
        ], [
            'phone_number.regex' => 'Enter a valid Tanzanian phone number (e.g. 0712345678 or +255712345678).',
        ]);

        if (empty($validated['phone_number']) && empty($validated['email'])) {
            throw ValidationException::withMessages([
                'phone_number' => 'Keep at least a phone number or an email address on your account.',
            ]);
        }

        $user->update($validated);

        return response()->json([
            'message' => 'Profile updated.',
            'user' => $this->userPayload($user->fresh()),
        ]);
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed|different:current_password',
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The current password is incorrect.',
            ]);
        }

        $user->update(['password' => $validated['password']]);

        return response()->json(['message' => 'Password updated successfully.']);
    }

    public function logoutOtherDevices(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'current_password' => 'required|string',
        ]);

        if (! Hash::check($request->input('current_password'), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The current password is incorrect.',
            ]);
        }

        $currentId = $user->currentAccessToken()?->id;
        $revoked = $user->tokens()->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();

        return response()->json([
            'message' => "Signed out {$revoked} other device(s).",
            'revoked_count' => $revoked,
            'active_tokens_count' => $user->tokens()->count(),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function dashboard(Request $request)
    {
        $user = $request->user();
        Event::autoCloseExpired();

        $events = Event::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->where(fn ($q) => $q
                ->where('user_id', $user->id)
                ->orWhereHas('users', fn ($q) => $q->whereKey($user->id))))
            ->withCount(['guests', 'invitations'])
            ->withSum('guests', 'amount_contributed')
            ->withSum('guests', 'paid_amount')
            ->orderBy('event_date')
            ->get();

        $eventIds = $events->pluck('id');
        $today = now()->toDateString();

        $activeUpcoming = $events
            ->filter(fn (Event $e) => $e->status === 'active' && (! $e->event_date || $e->event_date->toDateString() >= $today))
            ->values();

        $recentActivity = ActivityLog::whereIn('event_id', $eventIds)
            ->with(['event:id,name', 'user:id,name'])
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(fn (ActivityLog $log) => [
                'id' => $log->id,
                'event_id' => $log->event_id,
                'event_name' => $log->event?->name,
                'user_name' => $log->user?->name,
                'action' => $log->action,
                'description' => $log->description,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'user' => $this->userPayload($user),
            'stats' => [
                'total_events' => $events->count(),
                'active_events' => $activeUpcoming->count(),
                'total_guests' => (int) $events->sum('guests_count'),
                'total_invitations' => (int) $events->sum('invitations_count'),
                'total_pledged' => round((float) $events->sum('guests_sum_amount_contributed'), 2),
                'total_collected' => round((float) $events->sum('guests_sum_paid_amount'), 2),
                'whatsapp_balance' => (int) $events->sum('whatsapp_balance'),
                'sms_balance' => (int) $events->sum('sms_balance'),
            ],
            'upcoming_events' => $activeUpcoming->take(5)->map(fn (Event $e) => [
                'id' => $e->id,
                'name' => $e->name,
                'event_date' => $e->event_date?->toDateString(),
                'event_time' => $e->event_time,
                'location' => $e->location,
                'hall' => $e->hall,
                'status' => $e->status,
                'cover_image_url' => $e->cover_image_url,
                'guests_count' => (int) $e->guests_count,
                'invitations_count' => (int) $e->invitations_count,
                'total_pledged' => round((float) ($e->guests_sum_amount_contributed ?? 0), 2),
                'total_collected' => round((float) ($e->guests_sum_paid_amount ?? 0), 2),
                'whatsapp_balance' => (int) $e->whatsapp_balance,
                'sms_balance' => (int) $e->sms_balance,
                'can_send_whatsapp' => $user->canSendOnEvent($e, Event::CHANNEL_WHATSAPP),
                'can_send_sms' => $user->canSendOnEvent($e, Event::CHANNEL_SMS),
            ])->values(),
            'recent_activity' => $recentActivity,
        ]);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'is_admin' => $user->isAdmin(),
            'active_tokens_count' => $user->tokens()->count(),
        ];
    }
}
