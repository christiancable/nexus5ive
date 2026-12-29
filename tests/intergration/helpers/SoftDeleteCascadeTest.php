<?php

namespace Tests\Intergration\Helpers;

use App\Helpers\RestoreHelper;
use App\Helpers\ViewHelper;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SoftDeleteCascadeTest extends TestCase
{
    use RefreshDatabase;

    protected User $sysop;

    protected Section $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sysop = User::factory()->create();
        $this->home = Section::factory()->for($this->sysop, 'moderator')->home()->create();
    }

    private function topicIn(Section $section, int $posts = 2): Topic
    {
        $topic = Topic::factory()->for($section, 'section')->create();
        Post::factory()->count($posts)->for($topic, 'topic')->for($this->sysop, 'author')->create(['time' => now()]);

        return $topic;
    }

    private function childOf(Section $parent): Section
    {
        return Section::factory()->for($parent, 'parent')->for($this->sysop, 'moderator')->create();
    }

    #[Test]
    public function deleting_a_topic_gives_its_posts_and_views_the_topics_deletion_time(): void
    {
        $topic = $this->topicIn($this->home);
        ViewHelper::subscribeToTopic($this->sysop, $topic);

        $this->travel(5)->minutes();
        $topic->delete();

        $deletedAt = $topic->fresh()?->deleted_at ?? Topic::withTrashed()->find($topic->id)->deleted_at;
        $this->assertEquals(
            [$deletedAt->toDateTimeString()],
            Post::onlyTrashed()->where('topic_id', $topic->id)->pluck('deleted_at')->map->toDateTimeString()->unique()->values()->all()
        );
        $this->assertEquals($deletedAt->toDateTimeString(), $topic->views()->onlyTrashed()->first()->deleted_at->toDateTimeString());
    }

    #[Test]
    public function restoring_a_topic_leaves_posts_deleted_before_it_deleted(): void
    {
        // GIVEN a moderator deleted one post an hour before the whole topic was deleted
        $topic = $this->topicIn($this->home, posts: 3);
        $removedEarlier = $topic->posts()->first();
        $removedEarlier->delete();

        $this->travel(1)->hours();
        $topic->delete();

        // WHEN the topic is restored
        RestoreHelper::restoreTopicToSection(Topic::onlyTrashed()->findOrFail($topic->id), $this->home);

        // THEN the posts deleted with the topic come back, but the one removed earlier does not
        $this->assertSame(2, $topic->posts()->count());
        $this->assertTrue(Post::withTrashed()->findOrFail($removedEarlier->id)->trashed());
    }

    #[Test]
    public function deleting_a_section_gives_everything_beneath_it_the_sections_deletion_time(): void
    {
        $section = $this->childOf($this->home);
        $childSection = $this->childOf($section);
        $topic = $this->topicIn($childSection);

        $section->delete();
        $deletedAt = $section->deleted_at->toDateTimeString();

        $this->assertSame($deletedAt, Section::withTrashed()->findOrFail($childSection->id)->deleted_at->toDateTimeString());
        $this->assertSame($deletedAt, Topic::withTrashed()->findOrFail($topic->id)->deleted_at->toDateTimeString());
        $this->assertSame(
            [$deletedAt],
            Post::onlyTrashed()->where('topic_id', $topic->id)->pluck('deleted_at')->map->toDateTimeString()->unique()->values()->all()
        );
    }

    #[Test]
    public function restoring_a_section_restores_its_child_sections_and_their_topics(): void
    {
        // GIVEN a section with a child section holding a topic
        $section = $this->childOf($this->home);
        $childSection = $this->childOf($section);
        $topic = $this->topicIn($childSection);
        $destination = $this->childOf($this->home);

        // WHEN the section is deleted and then restored elsewhere
        $section->delete();
        RestoreHelper::restoreSectionToSection(Section::onlyTrashed()->findOrFail($section->id), $destination);

        // THEN the child section, its topic and the topic's posts are all back
        $this->assertFalse(Section::withTrashed()->findOrFail($childSection->id)->trashed());
        $this->assertSame($section->id, Section::findOrFail($childSection->id)->parent_id);
        $this->assertFalse(Topic::withTrashed()->findOrFail($topic->id)->trashed());
        $this->assertSame(2, $topic->posts()->count());
        $this->assertSame($destination->id, Section::findOrFail($section->id)->parent_id);
    }

    #[Test]
    public function restoring_a_section_leaves_a_topic_deleted_before_it_deleted(): void
    {
        $section = $this->childOf($this->home);
        $keptTopic = $this->topicIn($section);
        $removedEarlier = $this->topicIn($section);
        $removedEarlier->delete();

        $this->travel(1)->hours();
        $section->delete();
        RestoreHelper::restoreSectionToSection(Section::onlyTrashed()->findOrFail($section->id), $this->home);

        $this->assertFalse(Topic::withTrashed()->findOrFail($keptTopic->id)->trashed());
        $this->assertTrue(Topic::withTrashed()->findOrFail($removedEarlier->id)->trashed());
    }

    #[Test]
    public function restoring_a_topic_leaves_a_post_deleted_seconds_before_it_deleted(): void
    {
        // GIVEN a moderator deleted a spam post five seconds before deleting the whole topic
        $topic = $this->topicIn($this->home, posts: 2);
        $spam = Post::factory()->for($topic, 'topic')->for($this->sysop, 'author')->create(['time' => now()]);
        $spam->delete();

        $this->travel(5)->seconds();
        $topic->delete();

        // WHEN the topic is restored
        RestoreHelper::restoreTopicToSection(Topic::onlyTrashed()->findOrFail($topic->id), $this->home);

        // THEN the spam post stays deleted
        $this->assertSame(2, $topic->posts()->count());
        $this->assertTrue(Post::withTrashed()->findOrFail($spam->id)->trashed());
    }

    #[Test]
    public function restoring_a_section_leaves_a_topic_deleted_seconds_before_it_deleted(): void
    {
        $section = $this->childOf($this->home);
        $keptTopic = $this->topicIn($section);
        $removedEarlier = $this->topicIn($section);
        $removedEarlier->delete();

        $this->travel(5)->seconds();
        $section->delete();
        RestoreHelper::restoreSectionToSection(Section::onlyTrashed()->findOrFail($section->id), $this->home);

        $this->assertFalse(Topic::withTrashed()->findOrFail($keptTopic->id)->trashed());
        $this->assertTrue(Topic::withTrashed()->findOrFail($removedEarlier->id)->trashed());
    }
}
