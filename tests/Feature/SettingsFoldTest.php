<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The settings in the New topic, edit topic, edit section and new section panels fold away behind a toggle
 * (#726). The page renders them folded, even when a setting is on, and open only when the form comes back
 * with an error in one of them.
 */
class SettingsFoldTest extends TestCase
{
    use RefreshDatabase;

    private User $sysop;

    private Section $home;

    private Section $bar;

    private Topic $topic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sysop = User::factory()->create(['administrator' => false, 'username' => 'sysop']);
        $this->home = Section::factory()->for($this->sysop, 'moderator')->home()->create(['title' => 'Welcome']);
        $this->bar = Section::factory()->for($this->sysop, 'moderator')->for($this->home, 'parent')
            ->create(['title' => 'The Bar', 'allow_user_topics' => true, 'weight' => 3]);
        $this->topic = Topic::factory()->for($this->bar)->create(['title' => 'Friday night', 'readonly' => true, 'sticky' => true, 'weight' => 4]);
    }

    private function assertFolded(TestResponse $response, string $box, string $label): void
    {
        $response->assertSee('<div class="collapse" id="'.$box.'" data-settings-fold>', false)
            ->assertSee('data-bs-target="#'.$box.'"'."\n".'        aria-expanded="false" aria-controls="'.$box.'"', false)
            ->assertSee('<legend class="visually-hidden">'.$label.'</legend>', false);
    }

    private function assertOpen(TestResponse $response, string $box): void
    {
        $response->assertSee('<div class="collapse show" id="'.$box.'" data-settings-fold>', false)
            ->assertSee('data-bs-target="#'.$box.'"'."\n".'        aria-expanded="true" aria-controls="'.$box.'"', false);
    }

    /**
     * Saves the topic's edit form from its section page, following the redirect back.
     *
     * @param  array<string, mixed>  $changes
     */
    private function saveTopic(array $changes): TestResponse
    {
        return $this->actingAs($this->sysop)
            ->from(route('section.show', $this->bar))
            ->followingRedirects()
            ->patch(route('topic.update', $this->topic), [
                'id' => $this->topic->id,
                "topicUpdate{$this->topic->id}" => array_merge([
                    'id' => $this->topic->id,
                    'title' => 'Friday night',
                    'intro' => 'Who is out?',
                    'weight' => 4,
                    'readonly' => 1,
                    'sticky' => 1,
                ], $changes),
            ]);
    }

    /**
     * Saves the section editor from the parent's page, following the redirect back.
     *
     * @param  array<string, mixed>  $changes
     */
    private function saveSection(array $changes): TestResponse
    {
        return $this->actingAs($this->sysop)
            ->from(route('section.show', $this->home))
            ->followingRedirects()
            ->patch(route('section.update', $this->bar), [
                'id' => $this->bar->id,
                'form' => [
                    "section{$this->bar->id}" => array_merge([
                        'title' => 'The Bar',
                        'intro' => '',
                        'allow_user_topics' => 1,
                        'moderator' => 'sysop',
                        'weight' => 3,
                    ], $changes),
                ],
            ]);
    }

    /**
     * Submits the New section panel in The Bar, following the redirect back.
     *
     * @param  array<string, mixed>  $changes
     */
    private function createSection(array $changes): TestResponse
    {
        return $this->actingAs($this->sysop)
            ->from(route('section.show', $this->bar))
            ->followingRedirects()
            ->post(route('section.store'), array_merge([
                'parent_id' => $this->bar->id,
                'title' => 'The cellar',
                'intro' => '',
                'allow_user_topics' => 1,
                'moderator' => 'sysop',
                'weight' => 0,
            ], $changes));
    }

    /**
     * Submits the New topic panel in The Bar, following the redirect back.
     *
     * @param  array<string, mixed>  $changes
     */
    private function createTopic(array $changes): TestResponse
    {
        return $this->actingAs($this->sysop)
            ->from(route('section.show', $this->bar))
            ->followingRedirects()
            ->post(route('topic.store'), array_merge([
                'section_id' => $this->bar->id,
                'title' => 'Saturday night',
                'intro' => 'Who is out?',
                'readonly' => 1,
                'sticky' => 1,
                'secret' => 0,
                'weight' => 0,
            ], $changes));
    }

    #[Test]
    public function every_panel_starts_folded_even_when_its_settings_are_on(): void
    {
        $bar = $this->actingAs($this->sysop)->get(route('section.show', $this->bar));
        $this->assertFolded($bar, "topic-{$this->topic->id}-settings", 'Topic settings');
        $this->assertFolded($bar, "section-heading-{$this->bar->id}-settings", 'Section settings');
        $this->assertFolded($bar, 'new-section-settings', 'Section settings');
        $this->assertFolded($bar, 'new-topic-settings', 'Topic settings');

        $this->assertFolded($this->get(route('section.show', $this->home)), "section-{$this->bar->id}-settings", 'Section settings');
    }

    #[Test]
    public function only_new_topic_says_its_settings_are_for_moderators(): void
    {
        // The Bar has all four panels: New topic, the topic's editor, its own editor and New section
        $page = $this->actingAs($this->sysop)->get(route('section.show', $this->bar))
            ->assertSeeInOrder(['Topic settings', 'Moderators only', 'Start topic']);

        $this->assertSame(1, substr_count($page->getContent(), 'Moderators only'));
    }

    #[Test]
    public function an_order_error_opens_the_edit_topic_settings(): void
    {
        $this->assertOpen($this->saveTopic(['weight' => -1]), "topic-{$this->topic->id}-settings");
    }

    #[Test]
    public function a_title_error_leaves_the_edit_topic_settings_folded(): void
    {
        $this->assertFolded($this->saveTopic(['title' => '']), "topic-{$this->topic->id}-settings", 'Topic settings');
    }

    #[Test]
    public function a_moderator_error_opens_the_edit_section_settings(): void
    {
        $this->assertOpen($this->saveSection(['moderator' => 'nobody']), "section-{$this->bar->id}-settings");
    }

    #[Test]
    public function a_title_error_leaves_the_edit_section_settings_folded(): void
    {
        $this->assertFolded($this->saveSection(['title' => '']), "section-{$this->bar->id}-settings", 'Section settings');
    }

    #[Test]
    public function errors_in_its_settings_open_the_new_section_settings(): void
    {
        $this->assertOpen($this->createSection(['moderator' => 'nobody']), 'new-section-settings');
        $this->assertOpen($this->createSection(['weight' => -1]), 'new-section-settings');
    }

    #[Test]
    public function a_title_error_leaves_the_new_section_settings_folded(): void
    {
        $this->assertFolded($this->createSection(['title' => '']), 'new-section-settings', 'Section settings');
    }

    #[Test]
    public function an_order_error_opens_the_new_topic_settings(): void
    {
        $this->assertOpen($this->createTopic(['weight' => -1]), 'new-topic-settings');
    }

    #[Test]
    public function a_title_error_leaves_the_new_topic_settings_folded_with_the_chosen_settings_kept(): void
    {
        $response = $this->createTopic(['title' => '']);

        $this->assertFolded($response, 'new-topic-settings', 'Topic settings');
        $response->assertSee('id="new-topic-readonly"'."\n".'        aria-describedby="new-topic-readonly-help" checked', false);
    }
}
