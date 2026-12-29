<?php

namespace App\Http\Controllers;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Http\Request;

class AccountDeletionRequestController extends Controller
{
    public function create()
    {
        return view('legal.account-deletion');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'account_identifier' => 'required|string|max:255',
            'account_name' => 'nullable|string|max:255',
            'confirm_request' => 'accepted',
        ]);

        $identifier = trim($validated['account_identifier']);
        $user = User::findForLogin($identifier);

        AccountDeletionRequest::create([
            'requester_user_id' => $user?->id,
            'account_identifier' => $identifier,
            'account_name' => trim((string) ($validated['account_name'] ?? '')) ?: $user?->name,
        ]);

        return redirect()->route('account-deletion.create')->with('success',
            'Your request was received. We will verify account ownership before deleting account data.');
    }
}
