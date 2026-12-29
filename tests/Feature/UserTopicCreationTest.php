<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserTopicCreationTest extends TestCase
{
    use RefreshDatabase;

    protected User $moderator;

    protected User $normalUser;

    protected Section $home;

    protected Section $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = User::factory()->create();
        $this->normalUser = User::factory()->create();

        $this->home = Section::factory()
            ->for($this->moderator, 'moderator')
            ->home()->create();

        $this->section = Section::factory()
            ->for($this->moderator, 'moderator')
            ->for($this->home, 'parent')
            ->create(['allow_user_topics' => false]);
    }

    #[Test]
    public function moderator_can_always_create_topics(): void
    {
        $this->assertTrue($this->moderator->can('create', [Topic::class, $this->section]));
    }

    #[Test]
    public function regular_user_cannot_create_topics_by_default(): void
    {
        $this->assertFalse($this->normalUser->can('create', [Topic::class, $this->section]));
    }

    #[Test]
    public function regular_user_can_create_topics_when_section_allows(): void
    {
        $this->section->update(['allow_user_topics' => true]);

        $this->assertTrue($this->normalUser->can('create', [Topic::class, $this->section]));
    }

    #[Test]
    public function moderator_can_toggle_allow_user_topics_setting(): void
    {
        $response = $this->actingAs($this->moderator)
            ->patch(route('section.update', $this->section), [
                'id' => $this->section->id,
                'form' => [
                    "section{$this->section->id}" => [
                        'id' => $this->section->id,
                        'title' => $this->section->title,
                        'intro' => $this->section->intro,
                        'parent_id' => $this->section->parent_id,
                        'user_id' => $this->section->user_id,
                        'weight' => $this->section->weight ?? 0,
                        'allow_user_topics' => 1,
                    ],
                ],
            ]);

        $response->assertRedirect(route('section.show', $this->section));

        $this->section->refresh();
        $this->assertTrue($this->section->allow_user_topics);
    }

    #[Test]
    public function normal_user_can_create_topic_when_allowed(): void
    {
        $this->section->update(['allow_user_topics' => true]);

        $this->actingAs($this->normalUser)
            ->post(route('topic.store'), [
                'title' => 'My New Topic',
                'intro' => 'This is my topic introduction',
                'section_id' => $this->section->id,
                'secret' => 0,
                'readonly' => 0,
            ]);

        $topic = Topic::where('title', 'My New Topic')->first();
        $this->assertNotNull($topic);
        $this->assertEquals($this->section->id, $topic->section_id);

        // Verify an initial post was created
        $post = Post::where('topic_id', $topic->id)->first();
        $this->assertNotNull($post);
        $this->assertEquals('My New Topic', $post->title);
        $this->assertEquals('This is my topic introduction', $post->text);
        $this->assertEquals($this->normalUser->id, $post->user_id);
    }

    #[Test]
    public function normal_user_cannot_bypass_restrictions_via_post(): void
    {
        $this->section->update(['allow_user_topics' => true]);

        // Attempt to create topic with restricted options via direct POST
        $this->actingAs($this->normalUser)
            ->post(route('topic.store'), [
                'title' => 'Hacked Topic',
                'intro' => 'Trying to bypass',
                'section_id' => $this->section->id,
                'secret' => 1,
                'readonly' => 1,
                'weight' => 5,
            ]);

        // Topic should be created but with forced default values
        $topic = Topic::where('title', 'Hacked Topic')->first();
        $this->assertNotNull($topic);
        $this->assertEquals(0, $topic->secret);
        $this->assertEquals(0, $topic->readonly);
        $this->assertEquals(0, $topic->weight);
    }

    #[Test]
    public function moderator_can_set_secret_readonly_and_weight(): void
    {
        $this->actingAs($this->moderator)
            ->post(route('topic.store'), [
                'title' => 'Moderator Topic',
                'intro' => 'Created by moderator',
                'section_id' => $this->section->id,
                'secret' => 1,
                'readonly' => 1,
                'weight' => 5,
            ]);

        $topic = Topic::where('title', 'Moderator Topic')->first();
        $this->assertNotNull($topic);
        $this->assertEquals(1, $topic->secret);
        $this->assertEquals(1, $topic->readonly);
        $this->assertEquals(5, $topic->weight);

        // Verify NO initial post was created for moderator
        $post = Post::where('topic_id', $topic->id)->first();
        $this->assertNull($post);
    }

    #[Test]
    public function moderator_can_pin_a_new_topic_which_unpins_the_others(): void
    {
        $this->section->update(['allow_user_topics' => true]);
        $pinned = Topic::factory()->for($this->section)->create(['sticky' => true]);

        $this->actingAs($this->moderator)
            ->post(route('topic.store'), [
                'title' => 'Pinned Topic',
                'intro' => 'Keep me at the top',
                'section_id' => $this->section->id,
                'sticky' => 1,
            ])
            ->assertSessionHasNoErrors();

        $topic = Topic::where('title', 'Pinned Topic')->firstOrFail();
        $this->assertTrue($topic->sticky);
        $this->assertFalse($pinned->fresh()->sticky);
    }

    #[Test]
    public function normal_user_cannot_pin_a_new_topic(): void
    {
        $this->section->update(['allow_user_topics' => true]);
        $pinned = Topic::factory()->for($this->section)->create(['sticky' => true]);

        $this->actingAs($this->normalUser)
            ->post(route('topic.store'), [
                'title' => 'Not Pinned',
                'intro' => 'Trying to pin',
                'section_id' => $this->section->id,
                'sticky' => 1,
            ]);

        $this->assertFalse(Topic::where('title', 'Not Pinned')->firstOrFail()->sticky);
        $this->assertTrue($pinned->fresh()->sticky);
    }

    #[Test]
    public function a_new_topic_is_never_pinned_where_the_section_orders_topics_itself(): void
    {
        $this->actingAs($this->moderator)
            ->post(route('topic.store'), [
                'title' => 'Ordered Not Pinned',
                'intro' => 'Order decides here',
                'section_id' => $this->section->id,
                'sticky' => 1,
            ])
            ->assertSessionHasNoErrors();

        $this->assertFalse(Topic::where('title', 'Ordered Not Pinned')->firstOrFail()->sticky);
    }

    #[Test]
    public function the_pinned_switch_is_only_offered_where_topics_can_be_pinned(): void
    {
        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertSee('id="new-topic-readonly"', false)
            ->assertDontSee('id="new-topic-sticky"', false);

        $this->section->update(['allow_user_topics' => true]);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertSee('id="new-topic-sticky"', false);
    }

    #[Test]
    public function moderator_can_give_a_new_topic_an_order_above_ten(): void
    {
        $this->actingAs($this->moderator)
            ->post(route('topic.store'), [
                'title' => 'Far Down',
                'intro' => 'Ordered after the others',
                'section_id' => $this->section->id,
                'weight' => 49,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(49, Topic::where('title', 'Far Down')->firstOrFail()->weight);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidOrders(): array
    {
        return [
            'negative' => [-1],
            'fraction' => [1.5],
            'text' => ['first'],
        ];
    }

    #[Test]
    #[DataProvider('invalidOrders')]
    public function an_order_that_is_not_a_whole_number_from_zero_is_rejected(mixed $weight): void
    {
        $this->actingAs($this->moderator)
            ->post(route('topic.store'), [
                'title' => 'Bad Order',
                'intro' => 'Should not be created',
                'section_id' => $this->section->id,
                'weight' => $weight,
            ])
            ->assertSessionHasErrorsIn('topicCreate', ['weight']);

        $this->assertDatabaseMissing('topics', ['title' => 'Bad Order']);
    }

    #[Test]
    public function errors_reopen_the_new_topic_panel_beside_their_fields(): void
    {
        $this->actingAs($this->moderator)
            ->from(route('section.show', $this->section))
            ->followingRedirects()
            ->post(route('topic.store'), [
                'title' => '',
                'intro' => 'An intro without a title',
                'section_id' => $this->section->id,
            ])
            ->assertOk()
            ->assertSee('<div class="collapse show" id="new-topic">', false)
            ->assertSee('Give the topic a title: the subject to be discussed.')
            ->assertSee('An intro without a title');
    }

    #[Test]
    public function an_empty_introduction_comes_back_with_its_error_instead_of_crashing(): void
    {
        // empty fields are flashed back as null (ConvertEmptyStringsToNull), which the editor must accept
        $this->actingAs($this->moderator)
            ->from(route('section.show', $this->section))
            ->followingRedirects()
            ->post(route('topic.store'), [
                'title' => 'A title without an intro',
                'intro' => '',
                'section_id' => $this->section->id,
            ])
            ->assertOk()
            ->assertSee('Write a short introduction to say what the topic is about.')
            ->assertSee('A title without an intro');
    }

    #[Test]
    public function the_section_page_offers_a_new_topic_button_and_panel(): void
    {
        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertOk()
            ->assertSee('data-test="new-topic-button"', false)
            ->assertSee('New topic in '.$this->section->title)
            ->assertDontSee('Add New Topic');
    }

    #[Test]
    public function only_moderators_see_the_topic_settings(): void
    {
        $this->section->update(['allow_user_topics' => true]);

        $this->actingAs($this->moderator)
            ->get(route('section.show', $this->section))
            ->assertSee('id="new-topic-settings"', false)
            ->assertSee('name="sticky"', false)
            ->assertSee('name="weight"', false);

        $this->actingAs($this->normalUser)
            ->get(route('section.show', $this->section))
            ->assertSee('data-test="new-topic-form"', false)
            ->assertDontSee('id="new-topic-settings"', false)
            ->assertDontSee('name="sticky"', false)
            ->assertDontSee('name="weight"', false);
    }

    #[Test]
    public function members_who_cannot_start_topics_get_no_button(): void
    {
        $this->actingAs($this->normalUser)
            ->get(route('section.show', $this->section))
            ->assertOk()
            ->assertDontSee('data-test="new-topic-button"', false)
            ->assertDontSee('data-test="new-topic-form"', false);
    }
}
