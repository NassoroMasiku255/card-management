<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_view_profile_with_events_and_details(): void
    {
        $user = User::factory()->create([
            'name' => 'Nassoro Owner',
            'email' => 'nassoro@example.com',
            'phone_number' => '0712345678',
        ]);

        Event::create([
            'user_id' => $user->id,
            'name' => 'Harusi ya Amina',
            'event_date' => now()->addDays(10)->toDateString(),
            'location' => 'Dar es Salaam',
            'card_template' => 'classic',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Nassoro Owner')
            ->assertSee('255712345678')
            ->assertSee('Harusi ya Amina');
    }

    public function test_user_can_update_profile_details_and_normalize_phone_number(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'old@example.com',
            'phone_number' => null,
        ]);

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'New Name',
                'phone_number' => '+255 755 112 233',
                'email' => '',
            ])
            ->assertRedirect(route('profile.show'));

        $user->refresh();
        $this->assertSame('New Name', $user->name);
        $this->assertSame('255755112233', $user->phone_number);
        $this->assertNull($user->email);
    }

    public function test_user_cannot_clear_both_phone_and_email(): void
    {
        $user = User::factory()->create([
            'email' => 'keep@example.com',
            'phone_number' => '0712345678',
        ]);

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Test User',
                'phone_number' => '',
                'email' => '',
            ])
            ->assertSessionHasErrors(['phone_number', 'email']);
    }

    public function test_user_can_change_password_only_with_valid_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('oldpassword123'),
        ]);

        // Wrong current password is rejected.
        $this->actingAs($user)
            ->put(route('profile.password'), [
                'current_password' => 'wrongpass',
                'password' => 'newpassword456',
                'password_confirmation' => 'newpassword456',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('oldpassword123', $user->fresh()->password));

        // Valid current password updates password.
        $this->actingAs($user)
            ->put(route('profile.password'), [
                'current_password' => 'oldpassword123',
                'password' => 'newpassword456',
                'password_confirmation' => 'newpassword456',
            ])
            ->assertRedirect(route('profile.show'));

        $this->assertTrue(Hash::check('newpassword456', $user->fresh()->password));
    }

    public function test_user_can_revoke_mobile_tokens_and_sign_out_other_devices(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('secret12345'),
        ]);

        $user->createToken('scanner-phone-1', ['scanner']);
        $user->createToken('scanner-phone-2', ['scanner']);
        $this->assertSame(2, $user->tokens()->count());

        $this->actingAs($user)
            ->post(route('profile.logout-devices'), [
                'current_password' => 'secret12345',
            ])
            ->assertRedirect(route('profile.show'));

        $this->assertSame(0, $user->fresh()->tokens()->count());
    }
}
