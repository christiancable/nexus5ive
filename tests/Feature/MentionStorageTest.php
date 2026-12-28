<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A mention is unread for as long as its row exists; reading or clearing deletes it.
 */
class MentionStorageTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Post $post;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $section = Section::factory()->for($this->user, 'moderator')->create(['parent_id' => null]);
        $topic = Topic::factory()->create(['section_id' => $section->id]);
        $this->post = Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $this->user->id, 'time' => now()]);
    }

    #[Test]
    public function mentions_have_no_read_column(): void
    {
        $this->assertFalse(Schema::hasColumn('mentions', 'read'));
    }

    #[Test]
    public function a_mention_stays_until_it_is_cleared(): void
    {
        $this->user->addMention($this->post);
        $this->assertSame(1, $this->user->mentions()->count());

        $this->user->clearMentions();
        $this->assertSame(0, $this->user->mentions()->count());
    }

    #[Test]
    public function reading_a_post_removes_its_mention(): void
    {
        $this->user->addMention($this->post);

        $this->user->removeMentions([$this->post]);

        $this->assertSame(0, $this->user->mentions()->count());
    }
}
