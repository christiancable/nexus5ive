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
        $home = Section::factory()->for($this->moderator, 'moderator')->create(['parent_id' => null]);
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

        // the edit form posts to posts.update; the report link elsewhere on the page is a different URL
        $this->actingAs($this->author)
            ->get(route('topic.show', ['topic' => $this->topic->id]))
            ->assertOk()
            ->assertSee('action="'.route('posts.update', $newest->id).'"', false)
            ->assertDontSee('action="'.route('posts.update', $older->id).'"', false);
    }
}
