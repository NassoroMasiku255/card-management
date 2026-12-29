<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $identifierField = $request->has('login') ? 'login' : ($request->has('phone_number') && ! $request->filled('email') ? 'phone_number' : 'email');

        $validated = $request->validate([
            $identifierField => 'required|string|max:255',
            'password' => 'required|string',
        ], [
            "{$identifierField}.required" => 'Please enter your email address or phone number.',
        ]);

        $user = User::findForLogin($validated[$identifierField]);

        if ($user && Hash::check($validated['password'], $user->password)) {
            Auth::login($user, $request->boolean('remember'));
            $request->session()->regenerate();

            return redirect()->intended('/dashboard');
        }

        return back()->withErrors([
            $identifierField => 'The provided credentials do not match our records.',
        ])->onlyInput($identifierField);
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $normalizedPhone = User::normalizePhone($request->input('phone_number'));
        $trimmedEmail = trim((string) $request->input('email'));
        $request->merge([
            'phone_number' => $normalizedPhone,
            'email' => $trimmedEmail === '' ? null : mb_strtolower($trimmedEmail),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone_number' => 'required|string|min:9|max:30|unique:users,phone_number',
            'email' => 'nullable|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'accepted_terms' => 'accepted',
        ], [
            'phone_number.required' => 'Please enter a valid phone number.',
            'phone_number.min' => 'Please enter a valid phone number (e.g. 0712345678, 255712345678, or +255712345678).',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'phone_number' => $validated['phone_number'],
            'email' => $validated['email'] ?? null,
            'password' => Hash::make($validated['password']),
            'terms_accepted_at' => now(),
            'accepted_policy_version' => '2026-12-29',
        ]);

        Auth::login($user);

        return redirect('/dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
