<?php

namespace App\Helpers;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/*
   helper methods for dealing with activities
*/

class ActivityHelper
{
    /**
     * returns a collection of activities within the last NEXUS_RECENT_ACTIVITY minutes
     *
     * @return Collection of recent activities
     */
    public static function recentActivities()
    {

        $within = config('nexus.recent_activity');
        $activities = Activity::where('time', '>=', Carbon::now()->subMinutes($within))
            ->get();

        return $activities;
    }

    /**
     * Records what a user is doing now, for Who is Online, replacing what they were doing before.
     *
     * The stored text is HTML: the action, then the subject in <em>. Both are escaped here,
     * because subjects such as topic titles and usernames are written by users.
     *
     * @param  string  $action  what they are doing, such as 'Reading'
     * @param  string|null  $subject  what they are doing it to, such as a topic's title
     * @param  string|null  $route  where it is, such as the topic's URL
     */
    public static function recordActivity(User $user, string $action, ?string $subject = null, ?string $route = null): void
    {
        $text = e($action);
        if ($subject !== null) {
            $text .= ' <em>'.e($subject).'</em>';
        }

        $activity = Activity::firstOrNew(['user_id' => $user->id]);
        $activity->text = $text;
        $activity->route = $route;
        $activity->time = Carbon::now();
        $activity->save();
    }

    /**
     * removes any existing activity for the current user
     *
     * @param  int  $user_id  - the user id
     */
    public static function removeActivity($user_id)
    {
        Activity::where('user_id', $user_id)->delete();
    }
}
