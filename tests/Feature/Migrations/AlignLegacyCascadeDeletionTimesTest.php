<?php

namespace Tests\Feature\Migrations;

use App\Helpers\RestoreHelper;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The old cascade deleted children one by one just before their parent, so their deleted_at
 * is a few seconds earlier than the parent's. The migration gives them the parent's exact time.
 */
class AlignLegacyCascadeDeletionTimesTest extends TestCase
{
    use RefreshDatabase;

    private User $sysop;

    private Section $home;

    private Carbon $deletedAt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sysop = User::factory()->create();
        $this->home = Section::factory()->for($this->sysop, 'moderator')->home()->create();
        $this->deletedAt = Carbon::parse('2025-06-01 12:00:00');
    }

    #[Test]
    public function posts_deleted_moments_before_their_topic_are_restored_with_it(): void
    {
        // GIVEN a topic the old code deleted: its posts a second before it, and one post an hour before
        $topic = $this->topicIn($this->home);
        $cascaded = $this->postIn($topic);
        $removedEarlier = $this->postIn($topic);
        $this->trash($cascaded, $this->deletedAt->copy()->subSecond());
        $this->trash($removedEarlier, $this->deletedAt->copy()->subHour());
        $this->trash($topic, $this->deletedAt);

        // WHEN the migration runs and the topic is restored
        $this->migration()->up();
        RestoreHelper::restoreTopicToSection(Topic::onlyTrashed()->findOrFail($topic->id), $this->home);

        // THEN the cascaded post is back and the one removed earlier is not
        $this->assertFalse(Post::withTrashed()->findOrFail($cascaded->id)->trashed());
        $this->assertTrue(Post::withTrashed()->findOrFail($removedEarlier->id)->trashed());
    }

    #[Test]
    public function a_section_deleted_by_the_old_cascade_is_restored_with_everything_deleted_with_it(): void
    {
        // GIVEN a section the old code deleted: a child section 6 s before it, the child's topic
        // 4 s before that, and that topic's post a second before the topic
        $section = $this->sectionIn($this->home);
        $childSection = $this->sectionIn($section);
        $topic = $this->topicIn($childSection);
        $post = $this->postIn($topic);
        $this->trash($post, $this->deletedAt->copy()->subSeconds(11));
        $this->trash($topic, $this->deletedAt->copy()->subSeconds(10));
        $this->trash($childSection, $this->deletedAt->copy()->subSeconds(6));

        // AND a topic in the section that was deleted months before the section
        $removedEarlier = $this->topicIn($section);
        $this->trash($removedEarlier, $this->deletedAt->copy()->subMonths(9));
        $this->trash($section, $this->deletedAt);

        // WHEN the migration runs and the section is restored
        $this->migration()->up();
        RestoreHelper::restoreSectionToSection(Section::onlyTrashed()->findOrFail($section->id), $this->home);

        // THEN the child section, its topic and the topic's post are back
        $this->assertFalse(Section::withTrashed()->findOrFail($childSection->id)->trashed());
        $this->assertFalse(Topic::withTrashed()->findOrFail($topic->id)->trashed());
        $this->assertFalse(Post::withTrashed()->findOrFail($post->id)->trashed());

        // AND the topic removed earlier is not
        $this->assertTrue(Topic::withTrashed()->findOrFail($removedEarlier->id)->trashed());
    }

    #[Test]
    public function a_child_section_deleted_on_its_own_before_its_parent_keeps_its_time(): void
    {
        $section = $this->sectionIn($this->home);
        $childSection = $this->sectionIn($section);
        $childTopic = $this->topicIn($childSection);
        $childDeletedAt = $this->deletedAt->copy()->subDay();
        $this->trash($childTopic, $childDeletedAt->copy()->subSeconds(2));
        $this->trash($childSection, $childDeletedAt);
        $this->trash($section, $this->deletedAt);

        $this->migration()->up();

        $this->assertSame($childDeletedAt->toDateTimeString(), Section::withTrashed()->findOrFail($childSection->id)->deleted_at->toDateTimeString());
        $this->assertSame($childDeletedAt->toDateTimeString(), Topic::withTrashed()->findOrFail($childTopic->id)->deleted_at->toDateTimeString());
    }

    private function sectionIn(Section $parent): Section
    {
        return Section::factory()->for($parent, 'parent')->for($this->sysop, 'moderator')->create();
    }

    private function topicIn(Section $section): Topic
    {
        return Topic::factory()->for($section, 'section')->create();
    }

    private function postIn(Topic $topic): Post
    {
        return Post::factory()->for($topic, 'topic')->for($this->sysop, 'author')->create(['time' => $this->deletedAt->copy()->subYear()]);
    }

    /**
     * Sets deleted_at directly, as the old cascade left it, without the new cascade running.
     */
    private function trash(Section|Topic|Post $model, Carbon $deletedAt): void
    {
        DB::table($model->getTable())->where('id', $model->id)->update(['deleted_at' => $deletedAt]);
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_29_175611_align_legacy_cascade_deletion_times.php');
    }
}
