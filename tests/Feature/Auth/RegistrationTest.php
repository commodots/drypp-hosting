<?php

namespace Tests\Feature\Auth;

use App\Models\TransactionalNotification;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200)
            ->assertSee('at least 8 characters')
            ->assertSee('a lowercase letter')
            ->assertSee('an uppercase letter')
            ->assertSee('a number')
            ->assertSee('a symbol')
            ->assertSee('id="password_confirmation_status"', false)
            ->assertSee('data-loading-text="Creating account..."', false);
    }

    public function test_registration_rejects_passwords_that_do_not_match(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'mismatch@example.test',
            'password' => 'Complex!Password123',
            'password_confirmation' => 'Different!Password123',
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'mismatch@example.test']);
    }

    public function test_new_users_can_register(): void
    {
        Mail::fake();
        Notification::fake();

        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Complex!Password123',
            'password_confirmation' => 'Complex!Password123',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $user = User::where('email', 'test@example.com')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->assertDatabaseHas('transactional_notifications', [
            'user_id' => $user->id,
            'event_type' => 'customer_registration',
            'status' => 'sent',
        ]);
        $this->assertSame(1, TransactionalNotification::where('user_id', $user->id)->count());
    }
}
