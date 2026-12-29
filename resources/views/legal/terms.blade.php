@extends('layouts.app')

@section('title', 'Terms of Service')

@section('content')
<div class="mx-auto max-w-4xl">
    <a href="{{ route('home') }}" class="mb-5 inline-flex items-center gap-2 text-sm font-medium text-surface-500 hover:text-primary-600"><i class="fas fa-arrow-left"></i> NiaLike</a>
    <header class="card-surface border-l-4 border-primary-500 p-6 sm:p-8">
        <p class="text-xs font-bold uppercase tracking-widest text-primary-600">Hamasika Technology</p>
        <h1 class="mt-2 font-display text-3xl font-bold text-surface-900">Terms of Service</h1>
        <p class="mt-3 text-sm text-surface-500">Effective date: 29 December 2026 · Version 2026-12-29</p>
        <p class="mt-4 leading-relaxed text-surface-600">These terms govern your use of NiaLike, our event planning, invitation, guest management, messaging and check-in service. By creating an account or using NiaLike, you agree to these terms.</p>
    </header>

    <article class="card-surface mt-5 space-y-7 p-6 leading-relaxed text-surface-700 sm:p-8">
        <section><h2 class="text-lg font-bold text-surface-900">1. Who may use NiaLike</h2><p class="mt-2">You must be legally able to enter into an agreement in your jurisdiction. NiaLike is an organiser tool, not a public directory. Keep your account credentials private and provide accurate account information.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">2. Your account and event data</h2><p class="mt-2">You are responsible for the event information, guest names and contact details, contribution and payment records, invitation content, images and other material you add. You must have an appropriate lawful basis and any permissions required to upload guest data and contact guests. Only upload information needed to manage your event.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">3. Messaging and third-party services</h2><p class="mt-2">NiaLike can send WhatsApp messages through Meta's WhatsApp services and SMS through our configured SMS delivery provider. Delivery depends on recipient numbers, carrier/provider systems, network access, approved templates and available event message balances. We cannot guarantee delivery, timing, read receipts or recipient responses. You are responsible for using approved templates, complying with applicable messaging and anti-spam rules, and honoring opt-outs or objections.</p><p class="mt-2">NiaLike does not currently process event contributions or mobile-money payments. Payment amounts, methods and references entered by an organiser are records supplied by that organiser. Message top-up requests are not a payment checkout and do not charge a payment method through the app.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">4. Invitations, RSVP and public links</h2><p class="mt-2">Invitation links and QR cards are designed to be shared with guests. Anyone with a valid invitation link may be able to view the invitation information and submit an RSVP. Do not place confidential or sensitive information in invitation content. Organisers are responsible for checking event details and managing access to shared links.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">5. Acceptable use</h2><p class="mt-2">Do not use NiaLike to break laws, send unlawful or unsolicited messages, impersonate another person, upload content you do not have rights to use, interfere with service security, or access events or accounts without authorization. We may restrict access when needed to protect users, comply with law, or address misuse.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">6. Service availability and records</h2><p class="mt-2">We work to keep NiaLike available and accurate, but the service may be interrupted for maintenance, provider outages or circumstances outside our control. Organisers should keep appropriate independent records for important event and financial decisions. Message statuses and reports are operational records and may be delayed or updated by delivery providers.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">7. Your content and permissions</h2><p class="mt-2">You retain your rights to content you upload. You grant Hamasika Technology permission to host, process and display that content only as needed to provide, secure and support NiaLike and its event workflows.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">8. Suspension and termination</h2><p class="mt-2">You may stop using NiaLike at any time and request account deletion through the app or the <a class="font-semibold text-primary-600 underline" href="{{ route('account-deletion.create') }}">account deletion page</a>. We may suspend access for serious misuse, security reasons or legal compliance. Sections that by their nature should continue, including outstanding obligations and lawful record retention, survive termination.</p></section>
        <section><h2 class="text-lg font-bold text-surface-900">9. Disclaimers and liability</h2><p class="mt-2">NiaLike is provided on an "as available" basis. To the extent permitted by applicable law, Hamasika Technology is not responsible for indirect losses, missed messages caused by external providers, inaccurate user-entered records or a guest's decision not to respond. Nothing in these terms excludes liability that cannot legally be excluded.</p></section>
        <section>
            <h2 class="text-lg font-bold text-surface-900">10. Changes and contact</h2>
            <p class="mt-2">We may update these terms as the service changes. We will update the effective date on this page and, where appropriate, provide an in-app notice. For privacy questions, contact Hamasika Technology
                @if(config('nialike.support_email'))
                    at <a class="font-semibold text-primary-600 underline" href="mailto:{{ config('nialike.support_email') }}">{{ config('nialike.support_email') }}</a>.
                @else
                    using the support email published in the NiaLike Play Store listing.
                @endif
                For account deletion requests, use our <a class="font-semibold text-primary-600 underline" href="{{ route('account-deletion.create') }}">request page</a>.
            </p>
        </section>
        <p class="border-t border-surface-100 pt-5 text-xs text-surface-500">This document is a service terms draft for NiaLike. Have local counsel review it before public production use.</p>
    </article>
</div>
@endsection
