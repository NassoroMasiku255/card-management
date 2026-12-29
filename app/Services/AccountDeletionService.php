<?php

namespace App\Services;

use App\Models\AccountDeletionRequest;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\WebhookLog;
use App\Models\WhatsAppMessage;
use App\Support\Uploads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccountDeletionService
{
    public function delete(User $user, string $currentPassword): void
    {
        if ($user->isAdmin() && ! User::where('is_admin', true)->where('id', '!=', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'account' => 'Create or assign another administrator before deleting the last administrator account.',
            ]);
        }

        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The current password is incorrect.',
            ]);
        }

        $events = Event::where('user_id', $user->id)->get([
            'id', 'cover_image', 'card_template_path', 'single_card_template_path', 'double_card_template_path',
        ]);
        $eventIds = $events->pluck('id')->all();
        $guestIds = $eventIds === [] ? [] : Guest::whereIn('event_id', $eventIds)->pluck('id')->all();
        $files = $events->flatMap(fn (Event $event) => [
            $event->cover_image,
            $event->card_template_path,
            $event->single_card_template_path,
            $event->double_card_template_path,
        ])->filter()->values()->all();

        if ($eventIds !== []) {
            $files = array_merge($files, Invitation::whereIn('event_id', $eventIds)
                ->get(['card_image_path', 'card_original_path', 'qr_code_path'])
                ->flatMap(fn (Invitation $invitation) => [
                    $invitation->card_image_path,
                    $invitation->card_original_path,
                    $invitation->qr_code_path,
                    $invitation->card_stamped_source,
                ])->filter()->values()->all());
        }

        DB::transaction(function () use ($user, $eventIds, $guestIds): void {
            if ($eventIds !== []) {
                WhatsAppMessage::whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds)->delete();
                SmsMessage::whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds)->delete();
                WebhookLog::whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds)->delete();
                Event::whereIn('id', $eventIds)->delete();
            }

            $user->events()->detach();
            $user->tokens()->delete();

            if ($user->email) {
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            }

            DB::table('sessions')->where('user_id', $user->id)->delete();
            AccountDeletionRequest::where('requester_user_id', $user->id)->update([
                'requester_user_id' => null,
                'account_identifier' => null,
                'account_name' => null,
                'status' => 'fulfilled',
                'processed_at' => now(),
            ]);
            $user->delete();
        });

        foreach ($files as $file) {
            Uploads::delete($file);
        }
    }

    public function fulfillRequest(AccountDeletionRequest $deletionRequest, User $processor): void
    {
        $user = $deletionRequest->requester;
        if (! $user && $deletionRequest->account_identifier) {
            $user = User::findForLogin($deletionRequest->account_identifier);
        }

        if (! $user) {
            throw ValidationException::withMessages([
                'request' => 'No matching account was found. Verify the request before marking it fulfilled.',
            ]);
        }

        if ($user->isAdmin() && ($user->id === $processor->id
            || ! User::where('is_admin', true)->where('id', '!=', $user->id)->exists())) {
            throw ValidationException::withMessages([
                'request' => 'Another administrator must verify this request, and at least one administrator must remain.',
            ]);
        }

        $events = Event::where('user_id', $user->id)->get([
            'id', 'cover_image', 'card_template_path', 'single_card_template_path', 'double_card_template_path',
        ]);
        $eventIds = $events->pluck('id')->all();
        $guestIds = $eventIds === [] ? [] : Guest::whereIn('event_id', $eventIds)->pluck('id')->all();
        $files = $events->flatMap(fn (Event $event) => [
            $event->cover_image,
            $event->card_template_path,
            $event->single_card_template_path,
            $event->double_card_template_path,
        ])->filter()->values()->all();

        if ($eventIds !== []) {
            $files = array_merge($files, Invitation::whereIn('event_id', $eventIds)
                ->get(['card_image_path', 'card_original_path', 'qr_code_path'])
                ->flatMap(fn (Invitation $invitation) => [
                    $invitation->card_image_path,
                    $invitation->card_original_path,
                    $invitation->qr_code_path,
                    $invitation->card_stamped_source,
                ])->filter()->values()->all());
        }

        DB::transaction(function () use ($user, $eventIds, $guestIds, $deletionRequest, $processor): void {
            if ($eventIds !== []) {
                WhatsAppMessage::whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds)->delete();
                SmsMessage::whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds)->delete();
                WebhookLog::whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds)->delete();
                Event::whereIn('id', $eventIds)->delete();
            }

            $user->events()->detach();
            $user->tokens()->delete();
            if ($user->email) {
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            }
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();

            $deletionRequest->update([
                'requester_user_id' => null,
                'account_identifier' => null,
                'account_name' => null,
                'status' => 'fulfilled',
                'processed_by' => $processor->id,
                'processed_at' => now(),
            ]);
        });

        foreach ($files as $file) {
            Uploads::delete($file);
        }
    }
}
