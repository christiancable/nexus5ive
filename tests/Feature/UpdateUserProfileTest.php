<?php

namespace Tests\Feature;

use App\Models\Theme;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UpdateUserProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    /**
     * What the profile form sends when the user changes nothing.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => $this->user->name,
            'email' => $this->user->email,
            'popname' => $this->user->popname,
            'location' => $this->user->location,
            'favouriteMovie' => $this->user->favouriteMovie,
            'favouriteMusic' => $this->user->favouriteMusic,
            'about' => $this->user->about,
            'private' => '0',
            'viewLatestPostFirst' => '0',
            'theme_id' => $this->user->theme_id,
            'password' => '',
            'password_confirmation' => '',
        ], $overrides);
    }

    private function update(array $data): TestResponse
    {
        return $this->actingAs($this->user)->patch(route('users.update', $this->user), $data);
    }

    #[Test]
    public function a_user_can_update_their_profile(): void
    {
        $theme = Theme::factory()->create();

        $this->update($this->form([
            'name' => 'New Name',
            'popname' => 'New Popname',
            'about' => 'About me',
            'private' => '1',
            'viewLatestPostFirst' => '1',
            'theme_id' => $theme->id,
        ]))->assertRedirect(route('users.show', $this->user))->assertSessionHasNoErrors();

        $this->user->refresh();
        $this->assertSame('New Name', $this->user->name);
        $this->assertSame('New Popname', $this->user->popname);
        $this->assertSame('About me', $this->user->about);
        $this->assertTrue((bool) $this->user->private);
        $this->assertTrue((bool) $this->user->viewLatestPostFirst);
        $this->assertSame($theme->id, $this->user->theme_id);
    }

    #[Test]
    public function the_profile_form_cannot_change_the_username(): void
    {
        $original = $this->user->username;

        $this->update($this->form(['username' => 'someone-else']));
        $this->update($this->form(['username' => '']));

        $this->assertSame($original, $this->user->fresh()->username);
    }

    #[Test]
    public function the_profile_form_cannot_set_fields_it_does_not_show(): void
    {
        $this->update($this->form(['administrator' => true, 'banned' => true, 'totalPosts' => 9999]));

        $this->user->refresh();
        $this->assertFalse((bool) $this->user->administrator);
        $this->assertFalse((bool) $this->user->banned);
        $this->assertNotSame(9999, $this->user->totalPosts);
    }

    #[Test]
    public function a_user_cannot_take_another_users_email(): void
    {
        $other = User::factory()->create();

        $this->update($this->form(['email' => $other->email]))->assertSessionHasErrorsIn('userUpdate', 'email');

        $this->assertNotSame($other->email, $this->user->fresh()->email);
    }

    #[Test]
    public function the_email_check_ignores_the_id_in_the_request(): void
    {
        // the old rule ignored whichever user the request's own id field named
        $other = User::factory()->create();

        $this->update($this->form(['id' => $other->id, 'email' => $other->email]))
            ->assertSessionHasErrorsIn('userUpdate', 'email');
    }

    #[Test]
    public function a_user_can_keep_their_own_email(): void
    {
        $this->update($this->form())->assertSessionHasNoErrors();
    }

    #[Test]
    public function name_and_email_are_required(): void
    {
        $this->update($this->form(['name' => '', 'email' => '']))
            ->assertSessionHasErrorsIn('userUpdate', ['name', 'email']);

        $this->assertNotEmpty($this->user->fresh()->name);
    }

    #[Test]
    public function the_theme_must_exist(): void
    {
        $this->update($this->form(['theme_id' => 999999]))->assertSessionHasErrorsIn('userUpdate', 'theme_id');
    }

    #[Test]
    public function a_blank_password_keeps_the_current_one(): void
    {
        $hash = $this->user->password;

        $this->update($this->form())->assertSessionHasNoErrors();

        $this->assertSame($hash, $this->user->fresh()->password);
    }

    #[Test]
    public function a_new_password_must_be_confirmed_and_is_hashed(): void
    {
        $this->update($this->form(['password' => 'new-secret', 'password_confirmation' => 'other']))
            ->assertSessionHasErrorsIn('userUpdate', 'password');

        $this->update($this->form(['password' => 'new-secret', 'password_confirmation' => 'new-secret']))
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-secret', $this->user->fresh()->password));
    }
}
