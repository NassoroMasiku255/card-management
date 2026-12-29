@extends('layouts.app')

@section('title', 'Request Account Deletion')

@section('content')
<div class="mx-auto max-w-2xl">
    <a href="{{ route('home') }}" class="mb-5 inline-flex items-center gap-2 text-sm font-medium text-surface-500 hover:text-primary-600"><i class="fas fa-arrow-left"></i> NiaLike</a>
    <div class="card-surface overflow-hidden">
        <div class="border-b border-surface-100 bg-surface-50 p-6 sm:p-8">
            <p class="text-xs font-bold uppercase tracking-widest text-primary-600">Account and data control</p>
            <h1 class="mt-2 font-display text-2xl font-bold text-surface-900">Request account deletion</h1>
            <p class="mt-3 text-sm leading-relaxed text-surface-600">Use this form if you can no longer sign in to NiaLike. We will verify that the request concerns your account before processing it.</p>
        </div>
        <div class="p-6 sm:p-8">
            @if(session('success'))
                <div class="mb-5 rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-800">{{ session('success') }}</div>
            @endif
            @if($errors->any())
                <div class="mb-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('account-deletion.store') }}" class="space-y-5">
                @csrf
                <div>
                    <label class="label-field" for="account_identifier">Account phone number or email</label>
                    <input class="input-field" id="account_identifier" name="account_identifier" value="{{ old('account_identifier') }}" required autocomplete="email" placeholder="Phone number or email used to register">
                </div>
                <div>
                    <label class="label-field" for="account_name">Name on the account (optional)</label>
                    <input class="input-field" id="account_name" name="account_name" value="{{ old('account_name') }}" autocomplete="name">
                </div>
                <label class="flex items-start gap-3 text-sm text-surface-600">
                    <input type="checkbox" name="confirm_request" value="1" required class="mt-1 rounded border-surface-300 text-primary-600 focus:ring-primary-500">
                    <span>I am the account holder or authorized to request deletion. I understand that deletion of an owner account removes its owned events and associated guest, invitation, payment, message and uploaded-file data. Shared events owned by another user are not deleted.</span>
                </label>
                <button class="btn btn-primary w-full" type="submit">Submit deletion request</button>
            </form>
            <p class="mt-5 text-xs leading-relaxed text-surface-500">We may contact you through the account contact details to verify ownership. We aim to process verified requests within 30 days. Some records may be retained when required by law or needed to resolve a dispute. If you can sign in, you can delete your account directly from Profile in the app.</p>
        </div>
    </div>
</div>
@endsection
