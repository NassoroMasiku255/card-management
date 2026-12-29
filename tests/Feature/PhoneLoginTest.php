<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhoneLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_with_email_or_phone_number_in_any_format(): void
    {
        $user = User::factory()->create([
            'email' => 'nassoro@example.com',
            'phone_number' => '0712345678',
            'password' => Hash::make('secret123'),
        ]);

        $this->assertSame('255712345678', $user->fresh()->phone_number);

        // Login with email.
        $this->post('/login', [
            'email' => 'nassoro@example.com',
            'password' => 'secret123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        // Login with local 07... format.
        $this->post('/login', [
            'email' => '0712345678',
            'password' => 'secret123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        // Login with +255... format.
        $this->post('/login', [
            'email' => '+255 712 345 678',
            'password' => 'secret123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        // Login with bare 9 digits (712345678) and +2550... format.
        $this->post('/login', [
            'email' => '712345678',
            'password' => 'secret123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        $this->post('/login', [
            'email' => '+2550712345678',
            'password' => 'secret123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        // Wrong password fails.
        $this->post('/login', [
            'email' => '0712345678',
            'password' => 'wrong-pass',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_registration_requires_phone_number_and_allows_blank_email(): void
    {
        // Missing phone number is rejected even when email is given.
        $this->post('/register', [
            'name' => 'No Phone',
            'email' => 'nophone@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'accepted_terms' => true,
        ])->assertSessionHasErrors('phone_number');

        // Phone-only registration (blank email) succeeds and normalizes 07... -> 255...
        $this->post('/register', [
            'name' => 'Asha Phone Only',
            'phone_number' => '0755112233',
            'email' => '',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'accepted_terms' => true,
        ])->assertRedirect('/dashboard');

        $this->assertDatabaseHas('users', [
            'name' => 'Asha Phone Only',
            'phone_number' => '255755112233',
            'email' => null,
        ]);
        $this->post('/logout');

        // A second phone-only user with blank email also succeeds (null unique email).
        $this->post('/register', [
            'name' => 'Musa Second',
            'phone_number' => '+255 766 223 344',
            'email' => '   ',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'accepted_terms' => true,
        ])->assertRedirect('/dashboard');

        $this->assertDatabaseHas('users', [
            'name' => 'Musa Second',
            'phone_number' => '255766223344',
            'email' => null,
        ]);
        $this->post('/logout');

        // Admin can also create a phone-only user with blank email.
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Juma Staff',
            'phone_number' => '255713998877',
            'email' => '',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'name' => 'Juma Staff',
            'phone_number' => '255713998877',
            'email' => null,
        ]);
    }

    public function test_mobile_api_login_accepts_phone_number_or_email(): void
    {
        $user = User::factory()->create([
            'email' => 'scanner@example.com',
            'phone_number' => '0788123456',
            'password' => Hash::make('scannerpass'),
        ]);

        // Login via phone in `email` field.
        $this->postJson('/api/v1/login', [
            'email' => '0788123456',
            'password' => 'scannerpass',
        ])->assertOk()
            ->assertJsonPath('user.email', 'scanner@example.com')
            ->assertJsonPath('user.phone_number', '255788123456');

        // Login via `phone_number` field.
        $this->postJson('/api/v1/login', [
            'phone_number' => '+255788123456',
            'password' => 'scannerpass',
        ])->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }
}
