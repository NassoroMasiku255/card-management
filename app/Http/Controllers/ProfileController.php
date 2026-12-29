<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        $events = ($user->isAdmin()
            ? Event::query()
            : Event::where(function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->orWhereHas('users', fn ($q) => $q->where('users.id', $user->id));
            }))
            ->with(['users' => fn ($q) => $q->where('users.id', $user->id)])
            ->orderByDesc('event_date')
            ->get();

        $recentActivities = ActivityLog::with('event')
            ->where('user_id', $user->id)
            ->latest()
            ->limit(10)
            ->get();

        $activeTokensCount = $user->tokens()->count();

        return view('profile.show', compact(
            'user',
            'events',
            'recentActivities',
            'activeTokensCount',
        ));
    }

    public function update(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        $trimmedEmail = trim((string) $request->input('email'));
        $request->merge([
            'phone_number' => User::normalizePhone($request->input('phone_number')),
            'email' => $trimmedEmail === '' ? null : mb_strtolower($trimmedEmail),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone_number' => 'nullable|required_without:email|string|min:9|max:30|unique:users,phone_number,'.$user->id,
            'email' => 'nullable|required_without:phone_number|string|email|max:255|unique:users,email,'.$user->id,
        ], [
            'phone_number.required_without' => 'Please provide either a phone number or an email address.',
            'email.required_without' => 'Please provide either an email address or a phone number.',
            'phone_number.min' => 'Please enter a valid phone number (e.g. 0712345678, 255712345678, or +255712345678).',
        ]);

        $user->update([
            'name' => $validated['name'],
            'phone_number' => $validated['phone_number'] ?? null,
            'email' => $validated['email'] ?? null,
        ]);

        return redirect()
            ->route('profile.show')
            ->with('success', 'Your profile details have been updated.');
    }

    public function updatePassword(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.different' => 'Your new password must be different from your current password.',
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return redirect()
            ->route('profile.show')
            ->with('success', 'Your password has been changed successfully.');
    }

    public function logoutDevices(Request $request)
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
        ]);

        $revokedTokens = $user->tokens()->delete();
        Auth::logoutOtherDevices($validated['current_password']);

        return redirect()
            ->route('profile.show')
            ->with('success', "Signed out of other sessions and revoked {$revokedTokens} mobile/API token(s).");
    }

    public function destroy(Request $request, AccountDeletionService $deletionService)
    {
        $validated = $request->validate([
            'current_password' => 'required|string',
        ]);

        $deletionService->delete($request->user(), $validated['current_password']);

        Auth::guard('web')->forgetUser();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('success', 'Your NiaLike account and owned event data have been deleted.');
    }
}
