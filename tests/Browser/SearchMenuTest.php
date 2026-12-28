<?php

use App\Helpers\TreeHelper;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->home = Section::factory()->home()->create(['user_id' => $this->user->id, 'title' => 'Main Menu']);
    $this->topic = Topic::factory()->create(['section_id' => $this->home->id, 'title' => 'Favourite albums']);
    Post::factory()->create(['topic_id' => $this->topic->id, 'user_id' => $this->user->id, 'time' => now()]);
    TreeHelper::rebuild();
});

test('opening the search menu lists recent topics, and typing filters them', function () {
    actingAs($this->user);

    visit('/users')
        ->assertDontSee('Favourite albums')
        ->click('#mentiondropdown')
        ->assertSee('Favourite albums')
        ->type('#topicFilter', 'albu')
        ->assertSee('Favourite albums')
        ->type('#topicFilter', 'zzzz')
        ->assertDontSee('Favourite albums')
        ->assertSee('Search for');
});

test('a topic in the search menu can be opened', function () {
    actingAs($this->user);

    visit('/users')
        ->click('#mentiondropdown')
        ->click('Favourite albums')
        ->assertPathIs('/topic/'.$this->topic->id);
});
