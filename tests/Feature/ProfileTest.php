<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit profile');

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit profile');

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit profile');

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit profile');

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('edit profile');

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->fresh());
    }

    public function test_avatar_can_be_updated()
    {
        $user = User::factory()->create();

        foreach (['butt', 'guster'] as $avatar) {
            $response = $this
                ->actingAs($user)
                ->from(route('dashboard'))
                ->patch('/profile/avatar', [
                    'avatar' => $avatar,
                ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('dashboard'));

            $this->assertSame($avatar, $user->refresh()->avatar);
        }
    }

    public function test_avatar_can_be_updated_without_edit_profile_permission()
    {
        $user = User::factory()->create();
        // User does NOT have 'edit profile' permission

        $response = $this
            ->actingAs($user)
            ->from(route('dashboard'))
            ->patch('/profile/avatar', [
                'avatar' => 'guster',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $user->refresh();

        $this->assertSame('guster', $user->avatar);
    }

    public function test_avatar_can_be_cleared()
    {
        $user = User::factory()->create(['avatar' => 'butt']);

        $response = $this
            ->actingAs($user)
            ->from(route('dashboard'))
            ->patch('/profile/avatar', [
                'avatar' => null,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $user->refresh();

        $this->assertNull($user->avatar);
    }

    public function test_invalid_avatar_is_rejected()
    {
        $user = User::factory()->create(['avatar' => 'butt']);

        // A made-up one, an old generated face, and a character nobody can be.
        foreach (['invalid-avatar', 'bigears-7', 'toilet'] as $avatar) {
            $response = $this
                ->actingAs($user)
                ->from(route('profile.edit'))
                ->patch('/profile/avatar', [
                    'avatar' => $avatar,
                ]);

            $response
                ->assertSessionHasErrors('avatar')
                ->assertRedirect(route('profile.edit'));

            $this->assertSame('butt', $user->refresh()->avatar);
        }
    }

    public function test_the_migration_clears_old_avatars_and_keeps_the_characters()
    {
        $avatars = ['avatar-1', 'bigears-7', 'butt', 'guster', null];
        $users = array_map(
            fn ($avatar) => User::factory()->create(['avatar' => $avatar]),
            $avatars,
        );

        (require database_path('migrations/2027_01_01_000001_clear_generated_avatars.php'))->up();

        $this->assertSame(
            [null, null, 'butt', 'guster', null],
            array_map(fn (User $user) => $user->refresh()->avatar, $users),
        );
    }

    public function test_avatar_update_requires_authentication()
    {
        $response = $this->patch('/profile/avatar', [
            'avatar' => 'butt',
        ]);

        $response->assertRedirect('/login');
    }

    public function test_notification_preferences_can_be_updated()
    {
        $user = User::factory()->create([
            'email_notifications_enabled' => true,
        ]);

        $response = $this
            ->actingAs($user)
            ->from(route('dashboard'))
            ->patch('/profile/notifications/preferences', [
                'email_notifications_enabled' => false,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', __('messages.notifications.email.updated'))
            ->assertRedirect(route('dashboard'));

        $this->assertFalse($user->refresh()->email_notifications_enabled);
    }

    public function test_notification_preferences_require_boolean_value()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->patch('/profile/notifications/preferences', [
                'email_notifications_enabled' => 'nope',
            ]);

        $response
            ->assertSessionHasErrors('email_notifications_enabled')
            ->assertRedirect(route('profile.edit'));
    }

    public function test_locale_preference_can_be_updated()
    {
        $user = User::factory()->create([
            'locale' => null,
        ]);

        $response = $this
            ->actingAs($user)
            ->from(route('dashboard'))
            ->patch('/profile/locale/preference', [
                'locale' => 'es',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', __('messages.locale.updated'))
            ->assertRedirect(route('dashboard'));

        $this->assertSame('es', $user->refresh()->locale);
    }

    public function test_locale_preference_can_be_reset_to_automatic()
    {
        $user = User::factory()->create([
            'locale' => 'es',
        ]);

        $response = $this
            ->actingAs($user)
            ->patch('/profile/locale/preference', [
                'locale' => null,
            ]);

        $response->assertSessionHasNoErrors();

        $this->assertNull($user->refresh()->locale);
    }

    public function test_locale_preference_can_be_set_to_french()
    {
        $user = User::factory()->create([
            'locale' => null,
        ]);

        $response = $this
            ->actingAs($user)
            ->patch('/profile/locale/preference', [
                'locale' => 'fr',
            ]);

        $response->assertSessionHasNoErrors();

        $this->assertSame('fr', $user->refresh()->locale);
    }

    public function test_locale_preference_rejects_invalid_value()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->patch('/profile/locale/preference', [
                'locale' => 'de',
            ]);

        $response
            ->assertSessionHasErrors('locale')
            ->assertRedirect(route('profile.edit'));
    }
}
