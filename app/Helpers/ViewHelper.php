<?php

namespace App\Helpers;

use App\Enums\TopicReadStatus;
use App\Models\Topic;
use App\Models\User;
use App\Models\View;
use Illuminate\Support\Carbon;

class ViewHelper
{
    private static function findViewRecord(User $user, Topic $topic): ?View
    {
        return View::where('topic_id', $topic->id)->where('user_id', $user->id)->first();
    }

    /**
     * Records a user's read progress within a topic.
     * Only writes when the topic's latest post time has changed since the last visit.
     */
    public static function updateReadProgress(User $user, Topic $topic): void
    {
        $progress = self::findViewRecord($user, $topic);
        $latestPostTime = $topic->most_recent_post_time;

        if (! $progress) {
            $progress = new View;
            $progress->user_id = $user->id;
            $progress->topic_id = $topic->id;
            $progress->latest_view_date = $latestPostTime;
            $progress->save();
        } elseif ($progress->latest_view_date?->timestamp !== $latestPostTime?->timestamp) {
            $progress->latest_view_date = $latestPostTime;
            $progress->save();
        }
    }

    public static function getReadProgress(User $user, Topic $topic): Carbon|false
    {
        $view = self::findViewRecord($user, $topic);

        return $view ? $view->latest_view_date : false;
    }

    /**
     * The user's read status for a topic.
     */
    public static function topicStatus(User $user, Topic $topic): TopicReadStatus
    {
        return TopicReadStatus::for(self::findViewRecord($user, $topic), $topic->most_recent_post_time);
    }

    public static function unsubscribeFromTopic(User $user, Topic $topic): void
    {
        $progress = self::findViewRecord($user, $topic);

        if ($progress) {
            $progress->unsubscribed = true;
            $progress->update();
        } else {
            $progress = new View;
            $progress->user_id = $user->id;
            $progress->topic_id = $topic->id;
            $progress->latest_view_date = $topic->most_recent_post_time;
            $progress->unsubscribed = true;
            $progress->save();
        }
    }

    public static function subscribeToTopic(User $user, Topic $topic): void
    {
        $progress = self::findViewRecord($user, $topic);

        if ($progress) {
            $progress->unsubscribed = false;
            $progress->update();
        } else {
            $progress = new View;
            $progress->user_id = $user->id;
            $progress->topic_id = $topic->id;
            $progress->latest_view_date = $topic->most_recent_post_time;
            $progress->unsubscribed = false;
            $progress->save();
        }
    }

    /*
     * Updates the read progress of all previously read topics
     * with the latest post time of those topics.
     */
    public static function catchUpCatchUp(User $user): void
    {
        foreach ($user->views as $view) {
            if ($view->topic !== null) {
                self::updateReadProgress($user, $view->topic);
            }
        }
    }
}
