<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NiaLike · Create account</title>
    @include('partials.head-assets')
</head>
<body class="min-h-screen bg-surface-50 flex items-center justify-center relative overflow-hidden px-4 py-10">

    <div class="absolute -top-24 -right-24 w-80 h-80 bg-gold-200/50 rounded-full decorative-blob"></div>
    <div class="absolute -bottom-24 -left-24 w-96 h-96 bg-primary-200/50 rounded-full decorative-blob"></div>

    <a href="{{ route('home') }}" class="absolute left-5 top-5 z-10 inline-flex items-center gap-2 text-sm font-medium text-surface-500 transition hover:text-surface-800 sm:left-8 sm:top-8">
        <i class="fas fa-arrow-left text-xs"></i> Back to home
    </a>

    <div class="relative max-w-md w-full">
        <div class="text-center mb-8">
            <img src="{{ asset('images/nialike-logo.png') }}?v=3" alt="NiaLike by Hamasika Technology" class="mx-auto h-20 w-auto sm:h-24">
            <p class="text-surface-500 mt-4 text-sm">Create your event workspace</p>
        </div>

        <div class="card-surface shadow-soft-lg p-8">
            <h2 class="text-lg font-semibold text-surface-900 mb-6">Register</h2>

            @if($errors->any())
            <div class="bg-red-50 border border-red-200 text-red-600 px-4 py-3 rounded-xl mb-5 text-sm">
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
            @endif

            <form method="POST" action="{{ route('register') }}" class="space-y-5"
                data-loading-text="Creating your account..." data-loading-hint="Setting up your workspace.">
                @csrf
                <div>
                    <label class="label-field">Full Name</label>
                    <input type="text" name="name" value="{{ old('name') }}" required autofocus
                        class="input-field" placeholder="Your full name">
                </div>

                <div>
                    <label class="label-field">Phone Number *</label>
                    <input type="tel" name="phone_number" value="{{ old('phone_number') }}" required
                        class="input-field" placeholder="0712345678, 255712345678, or +255712345678">
                </div>

                <div>
                    <label class="label-field">Email Address <span class="text-surface-400 font-normal">(optional)</span></label>
                    <input type="email" name="email" value="{{ old('email') }}"
                        class="input-field" placeholder="you@example.com">
                </div>

                <div>
                    <label class="label-field">Password</label>
                    <input type="password" name="password" required
                        class="input-field" placeholder="Min. 8 characters">
                </div>

                <div>
                    <label class="label-field">Confirm Password</label>
                    <input type="password" name="password_confirmation" required
                        class="input-field" placeholder="Repeat password">
                </div>

                <label class="flex items-start gap-3 text-sm text-surface-600">
                    <input type="checkbox" name="accepted_terms" value="1" required @checked(old('accepted_terms')) class="mt-1 rounded border-surface-300 text-primary-600 focus:ring-primary-500">
                    <span>I agree to the <a href="{{ route('legal.terms') }}" target="_blank" class="font-semibold text-primary-600 underline">Terms of Service</a> and acknowledge the <a href="{{ route('legal.privacy') }}" target="_blank" class="font-semibold text-primary-600 underline">Privacy Policy</a>.</span>
                </label>

                <button type="submit" class="btn btn-primary btn-block py-3">
                    Create Account <i class="fas fa-arrow-right text-xs"></i>
                </button>
            </form>

            <p class="text-center text-sm text-surface-500 mt-6">
                Already have an account?
                <a href="{{ route('login') }}" class="text-primary-600 hover:text-primary-700 font-semibold">Sign in</a>
            </p>
        </div>
    </div>
    @include('partials.action-loader')
</body>
</html>
