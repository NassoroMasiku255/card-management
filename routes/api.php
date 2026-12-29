<?php

use App\Http\Controllers\Api\MobileAuthController;
use App\Http\Controllers\Api\MobileBudgetAndReportController;
use App\Http\Controllers\Api\MobileEventController;
use App\Http\Controllers\Api\MobileGuestController;
use App\Http\Controllers\Api\MobileInvitationController;
use App\Http\Controllers\Api\MobileScannerController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/login', [MobileAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/register', [MobileAuthController::class, 'register'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        // Auth, profile & dashboard
        Route::get('/me', [MobileAuthController::class, 'me']);
        Route::post('/account/delete', [MobileAuthController::class, 'deleteAccount'])->middleware('throttle:5,1');
        Route::post('/logout', [MobileAuthController::class, 'logout']);
        Route::put('/profile', [MobileAuthController::class, 'updateProfile']);
        Route::put('/profile/password', [MobileAuthController::class, 'updatePassword']);
        Route::post('/profile/logout-devices', [MobileAuthController::class, 'logoutOtherDevices']);
        Route::get('/dashboard', [MobileAuthController::class, 'dashboard']);

        // Existing scanner routes (kept 100% backward compatible for nialike-scaner)
        Route::get('/events', [MobileScannerController::class, 'events']);
        Route::get('/events/{event}', [MobileScannerController::class, 'show']);
        Route::post('/events/{event}/verify', [MobileScannerController::class, 'verify'])->middleware('throttle:120,1');
        Route::post('/events/{event}/check-in', [MobileScannerController::class, 'checkIn'])->middleware('throttle:120,1');

        // Full user mobile app routes (all non-admin capabilities)
        Route::prefix('app')->group(function () {
            Route::get('/events', [MobileEventController::class, 'index']);
            Route::post('/events', [MobileEventController::class, 'store']);
            Route::get('/events/{event}', [MobileEventController::class, 'show']);
            Route::match(['put', 'post'], '/events/{event}', [MobileEventController::class, 'update']);
            Route::delete('/events/{event}', [MobileEventController::class, 'destroy']);

            Route::post('/events/{event}/payment-methods', [MobileEventController::class, 'storePaymentMethod']);
            Route::delete('/events/{event}/payment-methods/{paymentMethod}', [MobileEventController::class, 'destroyPaymentMethod']);

            // Guests & payments
            Route::get('/events/{event}/guests', [MobileGuestController::class, 'index']);
            Route::post('/events/{event}/guests', [MobileGuestController::class, 'store']);
            Route::put('/events/{event}/guests/{guest}', [MobileGuestController::class, 'update']);
            Route::delete('/events/{event}/guests/{guest}', [MobileGuestController::class, 'destroy']);
            Route::patch('/events/{event}/guests/{guest}/invitation-eligibility', [MobileGuestController::class, 'toggleEligibility']);
            Route::post('/events/{event}/guests/{guest}/payments', [MobileGuestController::class, 'storePayment']);
            Route::delete('/events/{event}/guests/{guest}/payments/{payment}', [MobileGuestController::class, 'destroyPayment']);
            Route::post('/events/{event}/guests/{guest}/send-message', [MobileGuestController::class, 'sendMessage']);

            // Invitations & card templates
            Route::get('/events/{event}/invitations', [MobileInvitationController::class, 'index']);
            Route::post('/events/{event}/invitations/card-templates', [MobileInvitationController::class, 'updateCardTemplate']);
            Route::post('/events/{event}/invitations/{invitation}/upload-card', [MobileInvitationController::class, 'uploadCard']);
            Route::post('/events/{event}/invitations/{invitation}/card-type', [MobileInvitationController::class, 'updateCardType']);
            Route::post('/events/{event}/invitations/{invitation}/send', [MobileInvitationController::class, 'send']);
            Route::post('/events/{event}/invitations/{invitation}/send-sms', [MobileInvitationController::class, 'sendSms']);

            // Budget
            Route::get('/events/{event}/budget', [MobileBudgetAndReportController::class, 'budgetIndex']);
            Route::post('/events/{event}/budget', [MobileBudgetAndReportController::class, 'budgetStore']);
            Route::put('/events/{event}/budget/estimated-guests', [MobileBudgetAndReportController::class, 'budgetEstimatedGuests']);
            Route::put('/events/{event}/budget/{budgetItem}', [MobileBudgetAndReportController::class, 'budgetUpdate']);
            Route::delete('/events/{event}/budget/{budgetItem}', [MobileBudgetAndReportController::class, 'budgetDestroy']);

            // Reports & message balances / purchase
            Route::get('/events/{event}/report', [MobileBudgetAndReportController::class, 'paymentReport']);
            Route::get('/events/{event}/messages-report', [MobileBudgetAndReportController::class, 'messageReport']);
            Route::get('/events/{event}/messages/buy', [MobileBudgetAndReportController::class, 'buyMessagesInfo']);
            Route::post('/events/{event}/messages/buy', [MobileBudgetAndReportController::class, 'buyMessagesSubmit']);

            // Closing & thank-you
            Route::get('/events/{event}/closing', [MobileEventController::class, 'closingSummary']);
            Route::post('/events/{event}/closing/thank-you/{guest}', [MobileEventController::class, 'sendThankYou']);
            Route::post('/events/{event}/close', [MobileEventController::class, 'close']);
            Route::post('/events/{event}/reopen', [MobileEventController::class, 'reopen']);
        });
    });
});
