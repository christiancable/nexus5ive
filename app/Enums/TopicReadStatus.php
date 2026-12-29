<?php

namespace App\Enums;

use App\Models\View;
use Carbon\CarbonInterface;

/**
 * A user's read state for a topic. This is the single definition of
 * "has new posts", used by topic listings, the topic page and Next (leap).
 */
enum TopicReadStatus: string
{
    case NeverRead = 'never_read';
    case Read = 'read';
    case NewPosts = 'new_posts';
    case Unsubscribed = 'unsubscribed';

    /**
     * Works out the status from the user's view record (null if they have never
     * opened the topic) and the time of the topic's most recent post.
     */
    public static function for(?View $view, ?CarbonInterface $latestPostTime): self
    {
        if ($view === null) {
            return self::NeverRead;
        }

        if ($view->unsubscribed) {
            return self::Unsubscribed;
        }

        return self::hasNewPosts($view->latest_view_date, $latestPostTime) ? self::NewPosts : self::Read;
    }

    /**
     * A topic has new posts when its latest post is newer than the last one the user read.
     * Undated posts never count as new. A view with no read date counts as unread
     * once the topic has a dated post.
     */
    public static function hasNewPosts(?CarbonInterface $lastReadPostTime, ?CarbonInterface $latestPostTime): bool
    {
        if ($latestPostTime === null) {
            return false;
        }

        return $lastReadPostTime === null || $latestPostTime->greaterThan($lastReadPostTime);
    }

    public function isSubscribed(): bool
    {
        return $this !== self::Unsubscribed;
    }
}
