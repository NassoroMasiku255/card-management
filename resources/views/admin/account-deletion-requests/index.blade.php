@extends('layouts.app')

@section('title', 'Account Deletion Requests')

@section('content')
<div class="mb-6">
    <h1 class="font-display text-2xl font-bold text-surface-900">Account deletion requests</h1>
    <p class="mt-1 text-sm text-surface-500">Verify account ownership before fulfilling a request. Fulfilling deletes the account, its owned events and associated event records.</p>
</div>

<div class="card-surface overflow-hidden">
    @if($requests->isEmpty())
        <p class="p-8 text-center text-sm text-surface-500">No deletion requests.</p>
    @else
        <div class="divide-y divide-surface-100">
            @foreach($requests as $deletionRequest)
                <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold text-surface-900">{{ $deletionRequest->account_name ?: $deletionRequest->requester?->name ?: 'Account holder' }}</span>
                            <span class="badge {{ $deletionRequest->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-700' }}">{{ strtoupper($deletionRequest->status) }}</span>
                        </div>
                        <p class="mt-1 break-all text-sm text-surface-600">{{ $deletionRequest->account_identifier ?: $deletionRequest->requester?->email ?: $deletionRequest->requester?->phone_number ?: 'No identifier retained' }}</p>
                        <p class="mt-1 text-xs text-surface-400">Requested {{ $deletionRequest->created_at->format('d M Y, H:i') }}@if($deletionRequest->processor) · processed by {{ $deletionRequest->processor->name }} on {{ $deletionRequest->processed_at?->format('d M Y') }}@endif</p>
                    </div>
                    @if($deletionRequest->status === 'pending')
                        <form method="POST" action="{{ route('admin.account-deletion-requests.fulfill', $deletionRequest) }}" onsubmit="return confirm('Verify this request and permanently delete the account and all events owned by it? This cannot be undone.');">
                            @csrf
                            <button class="btn btn-danger" type="submit">Verify and delete account</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
        <div class="border-t border-surface-100 p-4">{{ $requests->links() }}</div>
    @endif
</div>
@endsection
