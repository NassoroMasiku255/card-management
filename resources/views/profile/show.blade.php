@extends('layouts.app')

@section('title', 'My Profile')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">

    <!-- Profile Header -->
    <div class="card-surface overflow-hidden border-l-4 border-primary-500">
        <div class="flex flex-col gap-5 p-5 sm:p-6 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-4 min-w-0">
                <div class="h-14 w-14 shrink-0 rounded-2xl bg-gold-100 text-gold-700 flex items-center justify-center text-xl font-bold">
                    {{ strtoupper(substr($user->name ?? 'U', 0, 1)) }}
                </div>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="font-display text-2xl font-bold text-surface-900 truncate">{{ $user->name }}</h1>
                        <span class="badge {{ $user->isAdmin() ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700' }}">
                            {{ $user->isAdmin() ? 'Administrator' : 'User' }}
                        </span>
                    </div>
                    <div class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-surface-500">
                        @if($user->phone_number)
                        <span><i class="fas fa-phone mr-1 text-surface-400"></i>{{ $user->phone_number }}</span>
                        @endif
                        @if($user->email)
                        <span><i class="fas fa-envelope mr-1 text-surface-400"></i>{{ $user->email }}</span>
                        @endif
                        <span><i class="fas fa-calendar-check mr-1 text-surface-400"></i>Joined {{ $user->created_at?->format('M Y') }}</span>
                    </div>
                </div>
            </div>

            <div class="flex shrink-0 flex-wrap items-center gap-3 text-center">
                <div class="rounded-xl border border-surface-200 bg-surface-50 px-4 py-2">
                    <p class="text-lg font-bold text-surface-900">{{ $events->count() }}</p>
                    <p class="text-[11px] text-surface-500">Events</p>
                </div>
                <div class="rounded-xl border border-surface-200 bg-surface-50 px-4 py-2">
                    <p class="text-lg font-bold text-surface-900">{{ $activeTokensCount }}</p>
                    <p class="text-[11px] text-surface-500">Mobile Devices</p>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Edit Profile Information -->
        <div class="card-surface p-6">
            <div class="mb-5">
                <h2 class="text-base font-semibold text-surface-900">Profile Details</h2>
                <p class="mt-0.5 text-xs text-surface-500">Update your display name, phone number, and email address used to sign in.</p>
            </div>

            <form method="POST" action="{{ route('profile.update') }}" class="space-y-4"
                data-loading-text="Saving profile..." data-loading-hint="Updating your account details."
                data-confirm="Save changes to your profile details?"
                data-confirm-title="Save Profile"
                data-confirm-button="Save Changes"
                data-confirm-variant="primary">
                @csrf
                @method('PUT')

                <div>
                    <label for="profileName" class="label-field">Full Name *</label>
                    <input type="text" id="profileName" name="name" value="{{ old('name', $user->name) }}" required class="input-field" placeholder="Your full name">
                </div>

                <div>
                    <label for="profilePhone" class="label-field">Phone Number <span class="text-surface-400 font-normal">(07..., 255..., or +255...)</span></label>
                    <input type="tel" id="profilePhone" name="phone_number" value="{{ old('phone_number', $user->phone_number) }}" class="input-field" placeholder="0712345678 or +255712345678">
                    <p class="mt-1 text-[11px] text-surface-400">You can sign in with this phone number and your password.</p>
                </div>

                <div>
                    <label for="profileEmail" class="label-field">Email Address <span class="text-surface-400 font-normal">(optional if phone number is set)</span></label>
                    <input type="email" id="profileEmail" name="email" value="{{ old('email', $user->email) }}" class="input-field" placeholder="you@example.com">
                </div>

                <div class="pt-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-floppy-disk"></i> Save Profile
                    </button>
                </div>
            </form>
        </div>

        <!-- Change Password -->
        <div class="card-surface p-6">
            <div class="mb-5">
                <h2 class="text-base font-semibold text-surface-900">Change Password</h2>
                <p class="mt-0.5 text-xs text-surface-500">Use a strong password of at least 8 characters to keep your account secure.</p>
            </div>

            <form method="POST" action="{{ route('profile.password') }}" class="space-y-4"
                data-loading-text="Updating password..." data-loading-hint="Saving your new password."
                data-confirm="Are you sure you want to change your password?"
                data-confirm-title="Change Password"
                data-confirm-button="Update Password"
                data-confirm-variant="warning">
                @csrf
                @method('PUT')

                <div>
                    <label for="currentPassword" class="label-field">Current Password *</label>
                    <input type="password" id="currentPassword" name="current_password" required autocomplete="current-password" class="input-field" placeholder="Enter your current password">
                </div>

                <div>
                    <label for="newPassword" class="label-field">New Password *</label>
                    <input type="password" id="newPassword" name="password" required minlength="8" autocomplete="new-password" class="input-field" placeholder="Min. 8 characters">
                </div>

                <div>
                    <label for="confirmNewPassword" class="label-field">Confirm New Password *</label>
                    <input type="password" id="confirmNewPassword" name="password_confirmation" required minlength="8" autocomplete="new-password" class="input-field" placeholder="Repeat new password">
                </div>

                <div class="pt-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-key"></i> Update Password
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Active Sessions & Mobile Devices -->
    <div class="card-surface p-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-surface-900">Sessions &amp; Connected Devices</h2>
                <p class="mt-0.5 text-xs text-surface-500">
                    Sign out of all other browser sessions and revoke all {{ $activeTokensCount }} active mobile scanner device token(s).
                </p>
            </div>
        </div>

        <form method="POST" action="{{ route('profile.logout-devices') }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end"
            data-loading-text="Signing out other devices..."
            data-confirm="Sign out all other browsers and revoke all mobile app tokens?"
            data-confirm-title="Sign Out Other Devices"
            data-confirm-button="Sign Out All"
            data-confirm-variant="danger">
            @csrf
            <div class="flex-1 max-w-sm">
                <label for="logoutDevicesPassword" class="label-field">Confirm Current Password *</label>
                <input type="password" id="logoutDevicesPassword" name="current_password" required autocomplete="current-password" class="input-field" placeholder="Enter current password to confirm">
            </div>
            <button type="submit" class="btn btn-outline text-red-600 border-red-200 hover:bg-red-50">
                <i class="fas fa-shield-halved"></i> Sign Out Other Devices
            </button>
        </form>
    </div>

    <!-- Delete Account -->
    <div class="card-surface border border-red-200 p-6">
        <h2 class="text-base font-semibold text-red-700">Delete Account</h2>
        <p class="mt-0.5 text-xs text-surface-500">
            Permanently deletes your account, the events you own, and their guests, invitations, messages and uploaded files. Events owned by someone else are not deleted.
        </p>

        <form method="POST" action="{{ route('profile.destroy') }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end"
            data-loading-text="Deleting your account..."
            data-confirm="This permanently deletes your account and all events you own. This cannot be undone."
            data-confirm-title="Delete Account"
            data-confirm-button="Delete Account"
            data-confirm-variant="danger">
            @csrf
            @method('DELETE')
            <div class="flex-1 max-w-sm">
                <label for="deleteAccountPassword" class="label-field">Confirm Current Password *</label>
                <input type="password" id="deleteAccountPassword" name="current_password" required autocomplete="current-password" class="input-field" placeholder="Enter current password to confirm">
            </div>
            <button type="submit" class="btn btn-outline text-red-600 border-red-200 hover:bg-red-50">
                <i class="fas fa-trash"></i> Delete Account
            </button>
        </form>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- My Events & Permissions -->
        <div class="card-surface overflow-hidden">
            <div class="border-b border-surface-100 px-6 py-4 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-semibold text-surface-900">My Events &amp; Access</h2>
                    <p class="mt-0.5 text-xs text-surface-500">Events you own or manage and your messaging permissions.</p>
                </div>
                <span class="badge bg-surface-100 text-surface-600">{{ $events->count() }}</span>
            </div>

            @if($events->isEmpty())
            <div class="p-6 text-center text-sm text-surface-500">No events assigned yet.</div>
            @else
            <div class="divide-y divide-surface-100 max-h-80 overflow-y-auto">
                @foreach($events as $event)
                @php
                    $isOwner = $event->user_id === $user->id;
                    $canWa = $user->canSendOnEvent($event, \App\Models\Event::CHANNEL_WHATSAPP);
                    $canSms = $user->canSendOnEvent($event, \App\Models\Event::CHANNEL_SMS);
                @endphp
                <div class="flex items-center justify-between gap-3 px-6 py-3.5 hover:bg-surface-50">
                    <div class="min-w-0">
                        <a href="{{ route('events.show', $event) }}" class="text-sm font-medium text-surface-900 hover:text-primary-600 truncate block">
                            {{ $event->name }}
                        </a>
                        <p class="text-xs text-surface-400">
                            {{ $event->event_date?->format('d M Y') }} · {{ $isOwner ? 'Owner' : ($user->isAdmin() ? 'Admin' : 'Manager') }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        @if($canWa)
                        <span class="badge bg-green-100 text-green-700">WhatsApp</span>
                        @endif
                        @if($canSms)
                        <span class="badge bg-blue-100 text-blue-700">SMS</span>
                        @endif
                        <span class="badge {{ $event->status === 'completed' ? 'bg-blue-100 text-blue-700' : 'bg-surface-100 text-surface-600' }}">
                            {{ ucfirst($event->status) }}
                        </span>
                    </div>
                </div>
                @endforeach
            </div>
            @endif
        </div>

        <!-- Recent Activity -->
        <div class="card-surface overflow-hidden">
            <div class="border-b border-surface-100 px-6 py-4 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-semibold text-surface-900">Recent Activity</h2>
                    <p class="mt-0.5 text-xs text-surface-500">Your latest actions across events.</p>
                </div>
            </div>

            @if($recentActivities->isEmpty())
            <div class="p-6 text-center text-sm text-surface-500">No recent activity recorded yet.</div>
            @else
            <div class="divide-y divide-surface-100 max-h-80 overflow-y-auto">
                @foreach($recentActivities as $log)
                <div class="px-6 py-3">
                    <p class="text-xs text-surface-800">{{ $log->description }}</p>
                    <p class="mt-0.5 text-[11px] text-surface-400">
                        {{ $log->event?->name ? $log->event->name . ' · ' : '' }}{{ $log->created_at?->diffForHumans() }}
                    </p>
                </div>
                @endforeach
            </div>
            @endif
        </div>
    </div>

</div>
@endsection
