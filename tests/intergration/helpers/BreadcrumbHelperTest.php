<?php

namespace Tests\Intergration\Helpers;

use App\Helpers\BreadcrumbHelper;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BreadcrumbHelperTest extends TestCase
{
    use RefreshDatabase;

    protected User $sysop;

    protected Section $home;

    protected Section $section;

    protected Section $subSection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sysop = User::factory()->create(['username' => 'sysop']);
        $this->home = Section::factory()->for($this->sysop, 'moderator')->create(['parent_id' => null, 'title' => 'Main Menu']);
        $this->section = Section::factory()->for($this->sysop, 'moderator')->for($this->home, 'parent')->create(['title' => 'Chat']);
        $this->subSection = Section::factory()->for($this->sysop, 'moderator')->for($this->section, 'parent')->create(['title' => 'Music']);
    }

    /**
     * @return array{title: string, route: string|null}
     */
    private function crumb(string $title, ?string $route = null): array
    {
        return ['title' => $title, 'route' => $route];
    }

    private function sectionUrl(Section $section): string
    {
        return route('section.show', ['section' => $section->id]);
    }

    #[Test]
    public function a_topic_trail_runs_from_home_through_each_parent_section(): void
    {
        $topic = Topic::factory()->create(['section_id' => $this->subSection->id, 'title' => 'Favourite albums']);

        $this->assertSame([
            $this->crumb('Main Menu', $this->sectionUrl($this->home)),
            $this->crumb('Chat', $this->sectionUrl($this->section)),
            $this->crumb('Music', $this->sectionUrl($this->subSection)),
            $this->crumb('Favourite albums'),
        ], BreadcrumbHelper::breadcrumbForTopic($topic));
    }

    #[Test]
    public function a_section_trail_ends_with_the_section_itself_unlinked(): void
    {
        $this->assertSame([
            $this->crumb('Main Menu', $this->sectionUrl($this->home)),
            $this->crumb('Chat', $this->sectionUrl($this->section)),
            $this->crumb('Music'),
        ], BreadcrumbHelper::breadcrumbForSection($this->subSection));
    }

    #[Test]
    public function the_home_sections_trail_is_just_itself(): void
    {
        $this->assertSame([$this->crumb('Main Menu')], BreadcrumbHelper::breadcrumbForSection($this->home));
    }

    #[Test]
    public function a_utility_page_trail_starts_at_home(): void
    {
        $this->assertSame([
            $this->crumb('Main Menu', $this->sectionUrl($this->home)),
            $this->crumb('Who is Online'),
        ], BreadcrumbHelper::breadcrumbForUtility('Who is Online'));
    }

    #[Test]
    public function a_user_profile_trail_goes_through_the_user_list(): void
    {
        $user = User::factory()->create(['username' => 'alice']);

        $this->assertSame([
            $this->crumb('Main Menu', $this->sectionUrl($this->home)),
            $this->crumb('Users', route('users.index')),
            $this->crumb('alice'),
        ], BreadcrumbHelper::breadcrumbForUser($user));
    }

    #[Test]
    public function the_home_section_is_the_top_level_section_not_just_the_first_row(): void
    {
        // a legacy database where the lowest id is not the top-level section
        $this->home->forceFill(['parent_id' => $this->section->id])->saveQuietly();
        $this->section->forceFill(['parent_id' => null])->saveQuietly();

        $this->assertTrue(Section::home()->is($this->section));
        $this->assertSame(
            $this->crumb('Chat', $this->sectionUrl($this->section)),
            BreadcrumbHelper::breadcrumbForUtility('Search')[0]
        );
        $this->get('/')->assertRedirect(); // guests are sent to log in
        $this->actingAs($this->sysop)->get(route('dashboard'))->assertRedirect($this->sectionUrl($this->section));
    }

    #[Test]
    public function pages_render_their_breadcrumbs(): void
    {
        $this->actingAs($this->sysop)
            ->get($this->sectionUrl($this->subSection))
            ->assertOk()
            ->assertSeeInOrder(['Main Menu', 'Chat', 'Music'])
            ->assertSee('<li class="breadcrumb-item active" aria-current="page">Music</li>', false);
    }
}
