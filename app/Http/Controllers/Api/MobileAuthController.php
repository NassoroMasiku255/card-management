<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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

        $token = $user->createToken($credentials['device_name'] ?? 'nialike-app', ['scanner'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request)
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => $user->phone_number,
            'is_admin' => $user->isAdmin(),
        ];
    }
}
