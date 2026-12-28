<?php

namespace Tests\Unit;

use App\Enums\ReportStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReportStatusTest extends TestCase
{
    /**
     * @return array<string, array{ReportStatus, ReportStatus, bool}>
     */
    public static function transitions(): array
    {
        return [
            'new to under review' => [ReportStatus::New, ReportStatus::UnderReview, true],
            'new to closed' => [ReportStatus::New, ReportStatus::Closed, true],
            'under review to closed' => [ReportStatus::UnderReview, ReportStatus::Closed, true],
            'closed reopened to under review' => [ReportStatus::Closed, ReportStatus::UnderReview, true],
            'under review back to new' => [ReportStatus::UnderReview, ReportStatus::New, false],
            'closed back to new' => [ReportStatus::Closed, ReportStatus::New, false],
            'staying new' => [ReportStatus::New, ReportStatus::New, true],
            'staying closed' => [ReportStatus::Closed, ReportStatus::Closed, true],
        ];
    }

    #[Test]
    #[DataProvider('transitions')]
    public function it_only_allows_workflow_transitions(ReportStatus $from, ReportStatus $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canTransitionTo($to));
    }

    #[Test]
    public function options_start_with_the_current_status(): void
    {
        $this->assertSame([ReportStatus::Closed, ReportStatus::UnderReview], ReportStatus::Closed->options());
        $this->assertSame([ReportStatus::New, ReportStatus::UnderReview, ReportStatus::Closed], ReportStatus::New->options());
    }

    #[Test]
    public function only_closed_reports_are_not_open(): void
    {
        $this->assertTrue(ReportStatus::New->isOpen());
        $this->assertTrue(ReportStatus::UnderReview->isOpen());
        $this->assertFalse(ReportStatus::Closed->isOpen());
    }
}
