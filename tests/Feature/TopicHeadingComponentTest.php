<?php

namespace Tests\Feature;

use App\Enums\TopicReadStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TopicHeadingComponentTest extends TestCase
{
    /**
     * @return array<string, array{TopicReadStatus, string}>
     */
    public static function statuses(): array
    {
        return [
            'unsubscribed' => [TopicReadStatus::Unsubscribed, 'text-muted'],
            'new posts' => [TopicReadStatus::NewPosts, 'text-danger'],
            'never read' => [TopicReadStatus::NeverRead, 'text-success'],
            'read' => [TopicReadStatus::Read, 'text-primary'],
        ];
    }

    #[Test]
    #[DataProvider('statuses')]
    public function it_styles_the_heading_for_each_read_status(TopicReadStatus $status, string $textClass): void
    {
        $this->blade('<x-topic-heading title="A topic" link="/topic/1" :status="$status" />', ['status' => $status])
            ->assertSee('A topic')
            ->assertSee($textClass);
    }
}
