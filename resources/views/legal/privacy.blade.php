@extends('layouts.app')

@section('title', 'Privacy Policy')

@section('content')
<div class="mx-auto max-w-4xl">
    <a href="{{ route('home') }}" class="mb-5 inline-flex items-center gap-2 text-sm font-medium text-surface-500 hover:text-primary-600"><i class="fas fa-arrow-left"></i> NiaLike</a>
    <header class="card-surface border-l-4 border-primary-500 p-6 sm:p-8">
        <p class="text-xs font-bold uppercase tracking-widest text-primary-600">Hamasika Technology</p>
        <h1 class="mt-2 font-display text-3xl font-bold text-surface-900">Privacy Policy</h1>
        <p class="mt-3 text-sm text-surface-500">Effective date: 29 December 2026 · Version 2026-12-29</p>
        <p class="mt-4 leading-relaxed text-surface-600">This policy describes how NiaLike handles information when organisers use our event-management service. It applies to the NiaLike Android app and website.</p>
    </header>

    <article class="card-surface mt-5 space-y-7 p-6 leading-relaxed text-surface-700 sm:p-8">
        <section><h2 class="text-lg font-bold text-surface-900">1. Information we handle</h2><ul class="mt-2 list-disc space-y-2 pl-5"><li><strong>Account data:</strong> name, phone number, optional email address, password hash, account/session and security records.</li><li><strong>Event and guest data:</strong> event names, dates, locations and contacts; guest names, phone numbers, optional email, categories, table assignments and organiser-entered contribution/payment amounts, methods and references.</li><li><strong>Invitation and attendance data:</strong> invitation identifiers and QR data, card images, delivery statuses, guest RSVP responses and check-in records.</li><li><strong>Messaging records:</strong> recipient phone numbers, message type/template, delivery/read/failure status, provider identifiers and error details needed to show message history and reconcile balances.</li><li><strong>Uploads:</strong> event cover images, invitation card templates and custom invitation images selected by the organiser.</li><li><strong>Camera:</strong> the app uses the camera only when an organiser opens the check-in scanner to read guest QR codes. NiaLike does not save or upload the camera images; only the scanned guest code is sent to verify the guest.</li><li><strong>Technical data:</strong> request/security logs and information needed to authenticate requests and operate the service. The Android app stores its login token using platform secure storage.</li></ul></section>
        <section><h2 class="text-lg font-bold text-surface-900">2. How we use information</h2><p class="mt-2">We use this information to create and secure accounts, manage events and guest lists, generate invitations and QR codes, record RSVPs and attendance, send messages requested by organisers, show delivery reports, provide support, prevent abuse and meet legal obligations.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">3. When information is shared</h2><p class="mt-2">We do not sell personal information. To provide a feature you request, relevant recipient numbers and message content are sent to Meta/WhatsApp for WhatsApp delivery or Swala SMS for normal SMS delivery. Hosting and infrastructure providers process data to operate the service. A guest who receives a public invitation link can see the invitation content made available through that link and submit an RSVP. We may disclose information when required by law or to protect the service and its users.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">4. Payments</h2><p class="mt-2">NiaLike records contribution amounts and payment references entered by event organisers; it does not collect card details or process event contributions. The message top-up request screen currently submits a request only and does not charge a payment method in-app.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">5. Storage, security and retention</h2><p class="mt-2">Data is stored on the service infrastructure configured by Hamasika Technology. We use access controls, authenticated API requests and encrypted HTTPS connections in transit. No online service can guarantee absolute security. We retain account and event data while needed to provide the service, comply with law, resolve disputes and protect legitimate operational records. Message providers may retain their own delivery records under their separate policies.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">6. Your choices and deletion</h2><p class="mt-2">You can update profile details and remove event records where the app allows. You can request deletion of your account and its owned-event data from Profile in the app, or submit a request on the public <a class="font-semibold text-primary-600 underline" href="{{ route('account-deletion.create') }}">account deletion page</a> if you cannot sign in. Requests are verified before processing. Deleting an account also deletes events owned by that account and related guest, invitation, payment, message and uploaded-file data; events shared with that user but owned by someone else are not deleted. Certain records may be retained when required by law or to resolve a dispute, and will be restricted to that purpose.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">7. Children's privacy</h2><p class="mt-2">NiaLike is an organiser and event-management service, not a service directed to children. Account holders should not enter children's personal information unless they have authority and a lawful basis to do so. If you believe information was submitted improperly, use the deletion request page.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">8. International processing and policy changes</h2><p class="mt-2">Our messaging, hosting and infrastructure providers may process information in locations outside your country. We will update this policy when our practices materially change and update the effective date shown above.</p></section>
        <section>
            <h2 class="text-lg font-bold text-surface-900">9. Contact</h2>
            <p class="mt-2">For privacy questions, contact Hamasika Technology
                @if(config('nialike.support_email'))
                    at <a class="font-semibold text-primary-600 underline" href="mailto:{{ config('nialike.support_email') }}">{{ config('nialike.support_email') }}</a>.
                @else
                    using the support email published in the NiaLike Play Store listing.
                @endif
                For account deletion, use the <a class="font-semibold text-primary-600 underline" href="{{ route('account-deletion.create') }}">NiaLike account request page</a>.
            </p>
        </section>
        <p class="border-t border-surface-100 pt-5 text-xs text-surface-500">This policy is a draft based on the current application behavior. Confirm all processors, hosting locations, retention periods and applicable legal obligations with your service providers and local counsel before public production use.</p>
    </article>
</div>
@endsection
