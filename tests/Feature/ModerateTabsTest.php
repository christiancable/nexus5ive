<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The View/Edit tabs shown to moderators for section headings, sub sections, topics and posts.
 */
class ModerateTabsTest extends TestCase
{
    use RefreshDatabase;

    protected User $moderator;

    protected Section $section;

    protected Topic $topic;

    protected Topic $otherTopic;

    protected function setUp(): void
    {
        parent::setUp();

        config(['nexus.recent_edit' => 300]);
        $this->moderator = User::factory()->create(['administrator' => false]);
        $home = Section::factory()->for($this->moderator, 'moderator')->home()->create();
        $this->section = Section::factory()->for($this->moderator, 'moderator')->for($home, 'parent')->create();
        Section::factory()->count(2)->for($this->moderator, 'moderator')->for($this->section, 'parent')->create();
        $this->topic = Topic::factory()->create(['section_id' => $this->section->id, 'weight' => 0]);
        $this->otherTopic = Topic::factory()->create(['section_id' => $this->section->id, 'weight' => 0]);
    }

    /**
     * @return list<string>
     */
    private function duplicateIds(string $html): array
    {
        preg_match_all('/\sid="([^"]+)"/', $html, $matches);

        return array_values(array_unique(array_diff_assoc($matches[1], array_unique($matches[1]))));
    }

    #[Test]
    public function every_tab_and_pane_on_a_moderated_section_page_has_a_unique_id(): void
    {
        $html = $this->actingAs($this->moderator)
            ->get(route('section.show', ['section' => $this->section->id]))
            ->assertOk()
            ->assertSee('id="topic-'.$this->topic->id.'-tab-edit"', false)
            ->assertSee('id="section-heading-'.$this->section->id.'-edit"', false)
            ->getContent();

        $this->assertSame([], $this->duplicateIds($html));
    }

    #[Test]
    public function the_cog_is_one_button_that_switches_its_own_record_between_view_and_edit(): void
    {
        $id = 'topic-'.$this->topic->id;

        $this->actingAs($this->moderator)
            ->get(route('section.show', ['section' => $this->section->id]))
            ->assertSeeInOrder([
                'class="nav-link" id="'.$id.'-tab-edit"',
                'data-edit-toggle data-view-pane="'.$id.'-view" data-edit-pane="'.$id.'-edit"',
                'aria-controls="'.$id.'-edit" aria-pressed="false"',
            ], false)
            ->assertSee('id="'.$id.'-edit" aria-labelledby="'.$id.'-tab-edit"', false)
            ->assertDontSee('-tab-view"', false)
            ->assertDontSee('data-bs-toggle="tab"', false);
    }

    #[Test]
    public function the_view_tab_shows_first(): void
    {
        $id = 'topic-'.$this->topic->id;

        $this->actingAs($this->moderator)
            ->get(route('section.show', ['section' => $this->section->id]))
            ->assertSee('class="tab-pane fade show active" id="'.$id.'-view"', false)
            ->assertSee('class="tab-pane fade" id="'.$id.'-edit"', false);
    }

    #[Test]
    public function the_edit_tab_opens_for_the_record_whose_form_has_errors(): void
    {
        $id = 'topic-'.$this->topic->id;
        $otherId = 'topic-'.$this->otherTopic->id;

        $this->actingAs($this->moderator)
            // as left in the session by a failed update of this topic
            ->withSession(['errors' => (new ViewErrorBag)->put('topicUpdate'.$this->topic->id, new MessageBag(['title' => 'Title is required']))])
            ->get(route('section.show', ['section' => $this->section->id]))
            ->assertSee('class="tab-pane fade show active" id="'.$id.'-edit"', false)
            ->assertSee('class="tab-pane fade" id="'.$id.'-view"', false)
            ->assertSee('class="nav-link active" id="'.$id.'-tab-edit"', false)
            ->assertSee('class="tab-pane fade show active" id="'.$otherId.'-view"', false);
    }

    #[Test]
    public function an_author_editing_their_own_post_sees_the_cog_menu_without_the_toggle(): void
    {
        $author = User::factory()->create(['administrator' => false]);
        $post = Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => $author->id, 'time' => now()]);

        $html = $this->actingAs($author)
            ->get(route('topic.show', ['topic' => $this->topic->id]))
            ->assertOk()
            ->assertSee('id="post-'.$post->id.'-tab-edit"', false)
            ->getContent();

        // the cog menu above the author's post is visible straight away
        $this->assertMatchesRegularExpression('/<ul class="[^"]*cog-menu\s*"/', $html);
    }

    #[Test]
    public function a_moderator_reading_a_topic_gets_a_hidden_cog_menu_for_each_post(): void
    {
        $post = Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => User::factory()->create()->id, 'time' => now()->subDay()]);

        $this->actingAs($this->moderator)
            ->get(route('topic.show', ['topic' => $this->topic->id]))
            ->assertSee('id="post-'.$post->id.'-tab-edit"', false)
            ->assertSee('cog-menu d-none', false);
    }
}
