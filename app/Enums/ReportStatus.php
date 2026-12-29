<?php

namespace App\Enums;

/**
 * The moderation workflow for a report:
 * - New can move to UnderReview or Closed
 * - UnderReview can move to Closed
 * - Closed can be reopened to UnderReview
 *
 * A report never goes back to New once a moderator has acted on it.
 */
enum ReportStatus: string
{
    case New = 'new';
    case UnderReview = 'under_review';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::UnderReview => 'Under Review',
            self::Closed => 'Closed',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::New => 'bg-warning text-dark',
            self::UnderReview => 'bg-info text-dark',
            self::Closed => 'bg-dark',
        };
    }

    /**
     * The statuses a report in this status may move to.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::New => [self::UnderReview, self::Closed],
            self::UnderReview => [self::Closed],
            self::Closed => [self::UnderReview],
        };
    }

    /**
     * Staying in the same status is allowed, so a moderator can add a note without changing it.
     */
    public function canTransitionTo(self $status): bool
    {
        return $status === $this || in_array($status, $this->allowedTransitions(), true);
    }

    /**
     * This status followed by the ones it can move to, for the moderator's status picker.
     *
     * @return list<self>
     */
    public function options(): array
    {
        return [$this, ...$this->allowedTransitions()];
    }

    public function isOpen(): bool
    {
        return $this !== self::Closed;
    }
}
