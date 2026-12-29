<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PostEditWindowTest extends TestCase
{
    use RefreshDatabase;

    protected User $moderator;

    protected User $author;

    protected Topic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        config(['nexus.recent_edit' => 300]);

        $this->moderator = User::factory()->create();
        $this->author = User::factory()->create();
        $home = Section::factory()->for($this->moderator, 'moderator')->home()->create();
        $this->topic = Topic::factory()->create(['section_id' => $home->id]);
    }

    private function postBy(User $user, array $attributes = []): Post
    {
        return Post::factory()->create(array_merge([
            'topic_id' => $this->topic->id,
            'user_id' => $user->id,
            'time' => now(),
        ], $attributes));
    }

    #[Test]
    public function an_author_can_edit_their_newest_recent_post(): void
    {
        $post = $this->postBy($this->author);

        $this->assertTrue($post->isEditableByAuthor($this->author));
        $this->assertTrue($this->author->can('update', $post));
    }

    #[Test]
    public function an_author_cannot_edit_a_post_once_someone_has_replied(): void
    {
        $post = $this->postBy($this->author);
        $this->postBy($this->moderator);

        $this->assertFalse($post->isEditableByAuthor($this->author));
        $this->assertFalse($this->author->can('update', $post));
    }

    #[Test]
    public function an_author_cannot_edit_a_post_after_the_edit_window(): void
    {
        $post = $this->postBy($this->author, ['time' => now()->subSeconds(301)]);

        $this->assertFalse($post->isEditableByAuthor($this->author));
    }

    #[Test]
    public function other_users_cannot_edit_someone_elses_post(): void
    {
        $post = $this->postBy($this->author);

        $this->assertFalse($post->isEditableByAuthor(User::factory()->create()));
    }

    #[Test]
    public function an_undated_post_is_not_editable_by_its_author(): void
    {
        $post = $this->postBy($this->author, ['time' => null]);

        $this->assertFalse($post->isEditableByAuthor($this->author));
        $this->assertFalse($this->author->can('update', $post));
    }

    #[Test]
    public function the_topic_page_offers_the_edit_form_only_for_the_authors_editable_post(): void
    {
        $older = $this->postBy($this->author, ['time' => now()->subMinute()]);
        $this->postBy($this->moderator, ['time' => now()->subSeconds(30)]);
        $newest = $this->postBy($this->author);

        $this->actingAs($this->author)
            ->get(route('topic.show', ['topic' => $this->topic->id]))
            ->assertOk()
            ->assertSee('id="post-'.$newest->id.'-edit"', false)
            ->assertSee('id="post-'.$newest->id.'-text"', false)
            ->assertDontSee('id="post-'.$older->id.'-edit"', false);
    }

    #[Test]
    public function a_moderator_edits_their_own_newest_post_from_its_own_menu_as_its_author(): void
    {
        $someoneElses = $this->postBy($this->author, ['time' => now()->subMinute()]);
        $own = $this->postBy($this->moderator);

        $page = $this->actingAs($this->moderator)
            ->get(route('topic.show', ['topic' => $this->topic->id]))
            ->assertOk()
            ->assertSee('id="post-'.$own->id.'-text"', false)
            ->assertSee('id="post-'.$own->id.'-delete"', false)
            ->assertDontSee('data-test="post-'.$own->id.'-moderator-panel"', false)
            ->assertSee('data-test="post-'.$someoneElses->id.'-moderator-panel"', false)
            ->getContent();

        $this->assertStringNotContainsString('d-none', $this->cogMenuClasses($page, $own));
        $this->assertStringContainsString('d-none', $this->cogMenuClasses($page, $someoneElses));
    }

    /**
     * The classes on a post's own cog menu, which is hidden (d-none) until the page's cog toggle is pressed.
     */
    private function cogMenuClasses(string $page, Post $post): string
    {
        $this->assertSame(1, preg_match('/id="post-'.$post->id.'"\s*>\s*<ul class="([^"]*)"/', $page, $match));

        return $match[1];
    }
}
