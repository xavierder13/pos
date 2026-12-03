<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SessionSetting;
use App\Models\User;
use Illuminate\Support\Facades\Password;

// Password expiry: never, or within N days (the user's own number, else the default in Session Settings).
class PasswordExpiryTest extends ApiTestCase
{
    private function token(User $user): string
    {
        $this->app['auth']->forgetGuards();   // each sign-in as a fresh request

        return $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret-password'])
            ->assertOk()->json('access_token');
    }

    public function test_password_expires_after_the_default_days_and_blocks_until_changed(): void
    {
        SessionSetting::current()->update(['password_expiry_days' => 30]);
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->travel(29)->days();
        $token = $this->token($user);
        $this->withToken($token)->getJson('/api/auth/init')->assertOk()
            ->assertJsonPath('user.must_change_password', false)
            ->assertJsonPath('user.password_expired', false);

        $this->travel(2)->days();
        $token = $this->token($user);   // sign-in still works: the SPA then shows only Change Password
        $this->withToken($token)->getJson('/api/auth/init')->assertOk()
            ->assertJsonPath('user.must_change_password', true)
            ->assertJsonPath('user.password_expired', true);
        $this->withToken($token)->getJson('/api/notifications')
            ->assertStatus(403)->assertJsonPath('code', 'password_change_required')
            ->assertJsonPath('message', 'Your password has expired. Choose a new one to continue.');

        // the same password again is refused
        $this->withToken($token)->putJson('/api/auth/profile', [
            'name' => $user->name, 'current_password' => 'secret-password',
            'password' => 'secret-password', 'password_confirmation' => 'secret-password',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->withToken($token)->putJson('/api/auth/profile', [
            'name' => $user->name, 'current_password' => 'secret-password',
            'password' => 'brand-new-password', 'password_confirmation' => 'brand-new-password',
        ])->assertOk()->assertJsonPath('user.must_change_password', false);

        $this->withToken($token)->getJson('/api/notifications')->assertOk();
        $this->assertTrue($user->fresh()->password_changed_at->isToday());
    }

    public function test_an_open_session_is_not_cut_off_when_the_password_expires(): void
    {
        SessionSetting::current()->update(['password_expiry_days' => 30]);
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->travelTo(now()->addDays(30)->subMinutes(5));
        $token = $this->token($user);   // signed in 5 minutes before expiry (a cashier mid-shift)
        $this->travel(10)->minutes();
        $this->assertTrue($user->fresh()->passwordExpired());
        $this->withToken($token)->getJson('/api/notifications')->assertOk();   // keeps working until the session ends

        $this->app['auth']->forgetGuards();
        $next = $this->token($user);   // the next sign-in asks for a new password
        $this->withToken($next)->getJson('/api/notifications')->assertStatus(403)->assertJsonPath('code', 'password_change_required');
    }

    public function test_an_administrator_request_keeps_its_own_message(): void
    {
        $user = User::factory()->create(['password' => 'secret-password', 'must_change_password' => true]);
        $this->withToken($this->token($user))->getJson('/api/notifications')
            ->assertStatus(403)->assertJsonPath('message', 'You must change your password before continuing.');
    }

    public function test_the_reset_link_refuses_the_expired_password(): void
    {
        SessionSetting::current()->update(['password_expiry_days' => 30]);
        $user = User::factory()->create(['password' => 'secret-password']);
        $this->travel(31)->days();
        $token = Password::createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'secret-password', 'password_confirmation' => 'secret-password',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->postJson('/api/auth/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'brand-new-password', 'password_confirmation' => 'brand-new-password',
        ])->assertOk();
        $this->assertFalse($user->fresh()->passwordExpired());
    }

    public function test_never_expires_and_own_days_override_the_default(): void
    {
        SessionSetting::current()->update(['password_expiry_days' => 30]);
        $never = User::factory()->create(['password' => 'secret-password', 'password_never_expires' => true]);
        $longer = User::factory()->create(['password' => 'secret-password', 'password_expiry_days' => 120]);
        $shorter = User::factory()->create(['password' => 'secret-password', 'password_expiry_days' => 7]);

        $this->travel(8)->days();
        $this->assertTrue($shorter->fresh()->passwordExpired());
        $this->assertFalse($longer->fresh()->passwordExpired());

        $this->travel(1000)->days();
        $this->assertFalse($never->fresh()->passwordExpired());
        $this->assertNull($never->fresh()->passwordExpiresAt());
        $this->withToken($this->token($never))->getJson('/api/notifications')->assertOk();
    }

    public function test_reset_link_restarts_the_clock(): void
    {
        SessionSetting::current()->update(['password_expiry_days' => 30]);
        $user = User::factory()->create(['password' => 'secret-password']);
        $this->travel(40)->days();
        $this->assertTrue($user->fresh()->passwordExpired());

        $user->forceFill(['password' => 'another-password'])->save();   // as PasswordResetController does
        $this->assertFalse($user->fresh()->passwordExpired());
    }

    public function test_administrator_sets_expiry_on_a_user_and_the_default_in_settings(): void
    {
        $this->actingAsAdmin();
        $role = Role::firstOrCreate(['name' => 'Cashier', 'guard_name' => 'web']);

        $this->getJson('/api/users/form-options')->assertOk()->assertJsonPath('password_expiry_default_days', SessionSetting::PASSWORD_DAYS_DEFAULT);

        $id = $this->postJson('/api/users', [
            'name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'secret-password', 'password_confirmation' => 'secret-password',
            'roles' => [$role->id], 'password_never_expires' => false, 'password_expiry_days' => 45,
        ])->assertCreated()
            ->assertJsonPath('data.password_expiry_days', 45)
            ->assertJsonPath('data.password_never_expires', false)
            ->json('data.id');
        $this->assertNotNull($this->getJson("/api/users/{$id}")->json('data.password_expires_at'));

        $this->putJson("/api/users/{$id}", [
            'name' => 'Ana', 'email' => 'ana@example.com', 'active' => true, 'roles' => [$role->id],
            'password_never_expires' => true, 'password_expiry_days' => null,
        ])->assertOk()->assertJsonPath('data.password_never_expires', true)->assertJsonPath('data.password_expires_at', null);

        $this->postJson('/api/users', [
            'name' => 'Ben', 'email' => 'ben@example.com', 'password' => 'secret-password', 'password_confirmation' => 'secret-password',
            'roles' => [], 'password_expiry_days' => 0,
        ])->assertStatus(422)->assertJsonValidationErrors('password_expiry_days');
        $this->postJson('/api/users', [
            'name' => 'Ben', 'email' => 'ben@example.com', 'password' => 'secret-password', 'password_confirmation' => 'secret-password',
            'roles' => [], 'password_expiry_days' => 366,
        ])->assertStatus(422)->assertJsonValidationErrors('password_expiry_days');

        $this->putJson('/api/session-settings', ['idle_timeout_minutes' => 30, 'session_lifetime_minutes' => 720, 'password_expiry_days' => 400])
            ->assertStatus(422)->assertJsonValidationErrors('password_expiry_days');
        $this->putJson('/api/session-settings', ['idle_timeout_minutes' => 30, 'session_lifetime_minutes' => 720, 'password_expiry_days' => 60])
            ->assertOk()->assertJsonPath('data.password_expiry_days', 60);
        $this->assertSame(60, SessionSetting::values()['password_expiry_days']);
    }
}
