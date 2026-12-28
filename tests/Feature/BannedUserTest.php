<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BannedUserTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_banned_user_cannot_log_in(): void
    {
        $user = User::factory()->create(['banned' => true]);

        $this->post('/login', ['username' => $user->username, 'password' => 'password'])
            ->assertSessionHasErrors(['username' => trans('auth.banned')]);

        $this->assertGuest();
    }

    #[Test]
    public function a_wrong_password_does_not_reveal_that_the_account_is_banned(): void
    {
        $user = User::factory()->create(['banned' => true]);

        $this->post('/login', ['username' => $user->username, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')])
            ->assertSessionDoesntHaveErrors('username');

        $this->assertGuest();
    }

    #[Test]
    public function a_signed_in_user_who_is_banned_is_signed_out_on_their_next_request(): void
    {
        $user = User::factory()->create();
        $home = Section::factory()->for($user, 'moderator')->create(['parent_id' => null]);
        $homePage = route('section.show', ['section' => $home->id]);

        $this->actingAs($user)->get($homePage)->assertOk();

        $user->forceFill(['banned' => true])->save();

        $this->get($homePage)
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => trans('auth.banned')]);

        $this->assertGuest();
    }

    #[Test]
    public function a_banned_users_json_request_is_refused(): void
    {
        $user = User::factory()->create(['banned' => true]);

        $this->actingAs($user)->getJson('/')->assertForbidden();

        $this->assertGuest();
    }

    #[Test]
    public function an_admin_can_ban_and_unban_a_user_from_the_command_line(): void
    {
        $user = User::factory()->create();

        $this->artisan('nexus:ban', ['username' => $user->username])
            ->expectsOutput("Banned {$user->username}.")
            ->assertSuccessful();
        $this->assertTrue($user->fresh()->banned);

        $this->artisan('nexus:ban', ['username' => $user->username])
            ->expectsOutput("{$user->username} is already banned.")
            ->assertSuccessful();

        $this->artisan('nexus:ban', ['username' => $user->username, '--unban' => true])
            ->expectsOutput("Lifted the ban on {$user->username}.")
            ->assertSuccessful();
        $this->assertFalse($user->fresh()->banned);
    }

    #[Test]
    public function banning_an_unknown_user_fails(): void
    {
        $this->artisan('nexus:ban', ['username' => 'nobody-here'])
            ->expectsOutput("User 'nobody-here' not found.")
            ->assertFailed();
    }
}
