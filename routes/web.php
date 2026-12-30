<?php

use App\Http\Controllers\AdminSmsTemplateController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AdminAccountDeletionRequestController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\AccountDeletionRequestController;
use App\Http\Controllers\AdminWhatsAppTemplateController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventBudgetController;
use App\Http\Controllers\EventClosingController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventPaymentMethodController;
use App\Http\Controllers\EventMessageBalanceController;
use App\Http\Controllers\EventMessageReportController;
use App\Http\Controllers\EventReportController;
use App\Http\Controllers\GuestController;
use App\Http\Controllers\GuestPaymentController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicInvitationController;
use App\Http\Controllers\ScannerController;
use App\Http\Controllers\SwalaSmsWebhookController;
use App\Http\Controllers\WebhookLogController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Public landing page
Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : view('landing');
})->name('home');

Route::get('/terms', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('/privacy-policy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/account-deletion', [AccountDeletionRequestController::class, 'create'])->name('account-deletion.create');
Route::post('/account-deletion', [AccountDeletionRequestController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('account-deletion.store');

// Auth routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Public guest invitation page (shared via WhatsApp or SMS)
Route::get('/invitation/{qrCode}', [PublicInvitationController::class, 'show'])->name('invitation.public');
Route::get('/invitation/{qrCode}/card', [PublicInvitationController::class, 'card'])->name('invitation.public.card');
Route::post('/invitation/{qrCode}/rsvp', [PublicInvitationController::class, 'rsvp'])->name('invitation.public.rsvp');

// WhatsApp Cloud API webhook: one public endpoint handling both
// the GET verification handshake and POST event delivery.
Route::match(['get', 'post'], '/webhook/whatsapp', WhatsAppWebhookController::class)
    ->middleware('whatsapp.signature')
    ->name('webhook.whatsapp');

// SwalaSMS delivery reports for Normal SMS.
Route::post('/webhook/sms', SwalaSmsWebhookController::class)
    ->middleware('swalasms.signature')
    ->name('webhook.sms');

// Authenticated routes
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // User profile & account security
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/profile/logout-devices', [ProfileController::class, 'logoutDevices'])->name('profile.logout-devices');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware('throttle:5,1')->name('profile.destroy');

    // Admin user and event access management
    Route::prefix('admin/users')->name('admin.users.')->group(function () {
        Route::get('/', [AdminUserController::class, 'index'])->name('index');
        Route::get('/create', [AdminUserController::class, 'create'])->name('create');
        Route::post('/', [AdminUserController::class, 'store'])->name('store');
        Route::get('/{user}/edit', [AdminUserController::class, 'edit'])->name('edit');
        Route::put('/{user}', [AdminUserController::class, 'update'])->name('update');
    });

    Route::prefix('admin/account-deletion-requests')->name('admin.account-deletion-requests.')->group(function () {
        Route::get('/', [AdminAccountDeletionRequestController::class, 'index'])->name('index');
        Route::post('/{deletionRequest}/fulfill', [AdminAccountDeletionRequestController::class, 'fulfill'])->name('fulfill');
    });

    // Admin WhatsApp Templates management & sync
    Route::prefix('admin/whatsapp-templates')->name('admin.whatsapp-templates.')->group(function () {
        Route::get('/', [AdminWhatsAppTemplateController::class, 'index'])->name('index');
        Route::post('/sync', [AdminWhatsAppTemplateController::class, 'sync'])->name('sync');
    });

    // Admin Normal SMS Templates CRUD
    Route::prefix('admin/sms-templates')->name('admin.sms-templates.')->group(function () {
        Route::get('/', [AdminSmsTemplateController::class, 'index'])->name('index');
        Route::post('/', [AdminSmsTemplateController::class, 'store'])->name('store');
        Route::put('/{smsTemplate}', [AdminSmsTemplateController::class, 'update'])->name('update');
        Route::delete('/{smsTemplate}', [AdminSmsTemplateController::class, 'destroy'])->name('destroy');
    });

    // Events
    Route::resource('events', EventController::class);

    // Guests (nested under events)
    Route::prefix('events/{event}')->name('events.')->group(function () {
        Route::post('/payment-methods', [EventPaymentMethodController::class, 'store'])->name('payment-methods.store');
        Route::delete('/payment-methods/{paymentMethod}', [EventPaymentMethodController::class, 'destroy'])->name('payment-methods.destroy');

        Route::get('/report', [EventReportController::class, 'show'])->name('report');
        Route::get('/messages-report', [EventMessageReportController::class, 'show'])->name('messages.report');
        Route::get('/messages/buy', [EventMessageBalanceController::class, 'buy'])->name('messages.buy');
        Route::post('/messages/buy', [EventMessageBalanceController::class, 'submitPurchase'])->name('messages.buy.submit');
        Route::post('/messages/balance', [EventMessageBalanceController::class, 'store'])->name('messages.balance.store');
        Route::get('/countdown-card', [EventController::class, 'countdownCard'])->name('countdown-card');

        // Event budget & vendor management
        Route::get('/budget', [EventBudgetController::class, 'index'])->name('budget.index');
        Route::get('/budget/report', [EventBudgetController::class, 'report'])->name('budget.report');
        Route::post('/budget', [EventBudgetController::class, 'store'])->name('budget.store');
        Route::put('/budget/estimated-guests', [EventBudgetController::class, 'updateEstimatedGuests'])->name('budget.estimated-guests');
        Route::put('/budget/{budgetItem}', [EventBudgetController::class, 'update'])->name('budget.update');
        Route::delete('/budget/{budgetItem}', [EventBudgetController::class, 'destroy'])->name('budget.destroy');

        Route::get('/guests', [GuestController::class, 'index'])->name('guests.index');
        Route::get('/guests/create', [GuestController::class, 'create'])->name('guests.create');
        Route::post('/guests', [GuestController::class, 'store'])->name('guests.store');
        Route::get('/guests/import', [GuestController::class, 'showImport'])->name('guests.import');
        Route::post('/guests/import', [GuestController::class, 'import'])->name('guests.import.store');
        Route::get('/guests/export', [GuestController::class, 'export'])->name('guests.export');
        Route::get('/guests/{guest}/edit', [GuestController::class, 'edit'])->name('guests.edit');
        Route::put('/guests/{guest}', [GuestController::class, 'update'])->name('guests.update');
        Route::patch('/guests/{guest}/invitation-eligibility', [GuestController::class, 'toggleInvitationEligibility'])->name('guests.invitation-eligibility');
        Route::delete('/guests/{guest}', [GuestController::class, 'destroy'])->name('guests.destroy');
        Route::post('/guests/{guest}/payments', [GuestPaymentController::class, 'store'])->name('guests.payments.store');
        Route::put('/guests/{guest}/payments/{payment}', [GuestPaymentController::class, 'update'])->name('guests.payments.update');
        Route::delete('/guests/{guest}/payments/{payment}', [GuestPaymentController::class, 'destroy'])->name('guests.payments.destroy');

        // Invitations
        Route::get('/invitations', [InvitationController::class, 'index'])->name('invitations.index');
        Route::post('/invitations/card-templates', [InvitationController::class, 'updateCardTemplates'])->name('invitations.card-templates');
        Route::get('/invitations/pending', [InvitationController::class, 'pending'])->name('invitations.pending');
        Route::get('/invitations/export', [InvitationController::class, 'export'])->name('invitations.export');
        Route::get('/invitations/{guest}/card', [InvitationController::class, 'card'])->name('invitations.card');
        Route::post('/invitations/{invitation}/upload-card', [InvitationController::class, 'uploadCard'])->name('invitations.upload-card');
        Route::post('/invitations/{invitation}/card-type', [InvitationController::class, 'updateCardType'])->name('invitations.card-type');
        Route::post('/invitations/{invitation}/send', [InvitationController::class, 'send'])->name('invitations.send');
        Route::post('/invitations/{invitation}/send-sms', [InvitationController::class, 'sendSms'])->name('invitations.send-sms');
        Route::post('/invitations/send-all', [InvitationController::class, 'sendAll'])->name('invitations.sendAll');
        Route::post('/invitations/{invitation}/resend', [InvitationController::class, 'resend'])->name('invitations.resend');
        Route::post('/guests/{guest}/send-message', [InvitationController::class, 'sendMessage'])->name('guests.send-message');

        // Event closing & post-event thank-you
        Route::get('/closing', [EventClosingController::class, 'index'])->name('closing.index');
        Route::post('/closing/thank-you/{guest}/whatsapp', [EventClosingController::class, 'sendWhatsApp'])->name('closing.thank-you.whatsapp');
        Route::post('/closing/thank-you/{guest}/sms', [EventClosingController::class, 'sendSms'])->name('closing.thank-you.sms');
        Route::post('/closing/thank-you/send-all', [EventClosingController::class, 'sendAll'])->name('closing.thank-you.send-all');
        Route::post('/close', [EventClosingController::class, 'close'])->name('close');
        Route::post('/reopen', [EventClosingController::class, 'reopen'])->name('reopen');

        // Scanner
        Route::get('/scanner', [ScannerController::class, 'index'])->name('scanner.index');
        Route::post('/scanner/verify', [ScannerController::class, 'verify'])->name('scanner.verify');
        Route::post('/scanner/check-in', [ScannerController::class, 'checkIn'])->name('scanner.checkIn');
    });

    // Download template
    Route::get('/guests/template/download', [GuestController::class, 'downloadTemplate'])->name('guests.template');

    // Webhook logs
    Route::get('/webhook-logs', [WebhookLogController::class, 'index'])->name('webhook-logs.index');
    Route::get('/webhook-logs/chats', [WebhookLogController::class, 'chats'])->name('webhook-logs.chats');
    Route::get('/webhook-logs/{webhookLog}/media', [WebhookLogController::class, 'media'])->name('webhook-logs.media');
    Route::get('/webhook-logs/{webhookLog}', [WebhookLogController::class, 'show'])->name('webhook-logs.show');
});
