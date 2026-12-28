<?php

namespace Tests\Unit;

use App\Enums\TopicReadStatus;
use App\Models\View;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TopicReadStatusTest extends TestCase
{
    #[Test]
    public function a_topic_with_no_view_record_is_never_read(): void
    {
        $this->assertSame(TopicReadStatus::NeverRead, TopicReadStatus::for(null, Carbon::now()));
    }

    #[Test]
    public function unsubscribed_wins_over_new_posts(): void
    {
        $view = $this->viewRecord(lastRead: Carbon::now()->subDay(), unsubscribed: true);

        $this->assertSame(TopicReadStatus::Unsubscribed, TopicReadStatus::for($view, Carbon::now()));
        $this->assertFalse(TopicReadStatus::Unsubscribed->isSubscribed());
    }

    /**
     * @return array<string, array{?Carbon, ?Carbon, TopicReadStatus}>
     */
    public static function readStates(): array
    {
        $earlier = Carbon::create(2026, 1, 1, 12);
        $later = Carbon::create(2026, 1, 2, 12);

        return [
            'latest post is newer than last read' => [$earlier, $later, TopicReadStatus::NewPosts],
            'latest post is the one last read' => [$later, $later->copy(), TopicReadStatus::Read],
            'latest post is older than last read (newer post deleted)' => [$later, $earlier, TopicReadStatus::Read],
            'topic only has undated posts' => [$earlier, null, TopicReadStatus::Read],
            'no read date and no dated posts' => [null, null, TopicReadStatus::Read],
            'no read date and a dated post arrives' => [null, $later, TopicReadStatus::NewPosts],
        ];
    }

    #[Test]
    #[DataProvider('readStates')]
    public function subscribed_topics_are_read_or_have_new_posts(?Carbon $lastRead, ?Carbon $latestPost, TopicReadStatus $expected): void
    {
        $status = TopicReadStatus::for($this->viewRecord(lastRead: $lastRead), $latestPost);

        $this->assertSame($expected, $status);
        $this->assertTrue($status->isSubscribed());
    }

    private function viewRecord(?Carbon $lastRead, bool $unsubscribed = false): View
    {
        $view = new View;
        $view->latest_view_date = $lastRead;
        $view->unsubscribed = $unsubscribed;

        return $view;
    }
}
