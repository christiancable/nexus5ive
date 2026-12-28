<?php

namespace Tests\Feature\Livewire;

use App\Helpers\TreeHelper;
use App\Livewire\SearchMenu;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SearchMenuTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Section $home;

    protected Topic $recentTopic;

    protected Topic $oldTopic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->home = Section::factory()->for($this->user, 'moderator')->home()->create(['title' => 'Main Menu']);
        $this->recentTopic = $this->topicWithPostAt('Favourite albums', now()->subDay());
        $this->oldTopic = $this->topicWithPostAt('Millennium bug', now()->subYears(5));

        // creating a topic rebuilds the tree before its post exists; adding a post does not
        TreeHelper::rebuild();
    }

    private function topicWithPostAt(string $title, \DateTimeInterface $time): Topic
    {
        $topic = Topic::factory()->create(['section_id' => $this->home->id, 'title' => $title]);
        Post::factory()->create(['topic_id' => $topic->id, 'user_id' => $this->user->id, 'time' => $time]);

        return $topic;
    }

    #[Test]
    public function a_page_does_not_carry_the_tree_until_the_menu_is_opened(): void
    {
        $html = $this->actingAs($this->user)
            ->get(route('users.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Favourite albums', $html);
        $this->assertStringNotContainsString('Millennium bug', $html);
    }

    #[Test]
    public function the_tree_is_not_a_public_property(): void
    {
        $component = Livewire::actingAs($this->user)->test(SearchMenu::class)->call('load');

        $this->assertArrayNotHasKey('locations', $component->instance()->all());
        $this->assertStringNotContainsString('Millennium bug', json_encode($component->snapshot));
    }

    #[Test]
    public function opening_the_menu_lists_sections_and_recent_topics(): void
    {
        Livewire::actingAs($this->user)->test(SearchMenu::class)
            ->assertDontSee('Favourite albums')
            ->call('load')
            ->assertSee('Main Menu')
            ->assertSee('Favourite albums')
            ->assertDontSee('Millennium bug');
    }

    #[Test]
    public function unticking_only_recent_lists_old_topics_too(): void
    {
        Livewire::actingAs($this->user)->test(SearchMenu::class)
            ->call('load')
            ->set('showRecent', false)
            ->assertSee('Favourite albums')
            ->assertSee('Millennium bug');
    }

    #[Test]
    public function typing_filters_the_locations(): void
    {
        Livewire::actingAs($this->user)->test(SearchMenu::class)
            ->call('load')
            ->set('showRecent', false)
            ->set('searchTerm', 'millen')
            ->assertSee('Millennium bug')
            ->assertDontSee('Favourite albums');
    }

    #[Test]
    public function a_search_with_no_matching_locations_offers_a_full_search(): void
    {
        Livewire::actingAs($this->user)->test(SearchMenu::class)
            ->call('load')
            ->set('searchTerm', 'zzzzzz')
            ->assertSee('Search for')
            ->call('performSearch')
            ->assertRedirect('/search/zzzzzz');
    }

    #[Test]
    public function an_empty_search_term_does_not_raise_a_deprecation(): void
    {
        $this->assertSame('', Livewire::actingAs($this->user)->test(SearchMenu::class)->get('searchTerm'));
    }
}
