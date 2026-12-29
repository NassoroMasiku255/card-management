<?php

namespace App\Http\Controllers;

use App\Models\AccountDeletionRequest;
use App\Services\AccountDeletionService;
use Illuminate\Support\Facades\Auth;

class AdminAccountDeletionRequestController extends Controller
{
    public function index()
    {
        $this->authorizeAdmin();
        $requests = AccountDeletionRequest::with(['requester', 'processor'])
            ->latest()
            ->paginate(30);

        return view('admin.account-deletion-requests.index', compact('requests'));
    }

    public function fulfill(AccountDeletionRequest $deletionRequest, AccountDeletionService $service)
    {
        $this->authorizeAdmin();
        abort_if($deletionRequest->status === 'fulfilled', 404);

        $service->fulfillRequest($deletionRequest, Auth::user());

        return redirect()->route('admin.account-deletion-requests.index')
            ->with('success', 'The account and owned event data were deleted; the request record was anonymized.');
    }

    private function authorizeAdmin(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403, 'Administrator access required.');
    }
}
