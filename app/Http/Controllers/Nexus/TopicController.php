<?php

namespace App\Http\Controllers\Nexus;

use App\Helpers\ActivityHelper;
use App\Helpers\BreadcrumbHelper;
use App\Helpers\FlashHelper;
use App\Helpers\ViewHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nexus\DestroyTopic;
use App\Http\Requests\Nexus\MoveTopic;
use App\Http\Requests\Nexus\StoreTopic;
use App\Http\Requests\Nexus\SubscribeTopic;
use App\Http\Requests\Nexus\UpdateTopic;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TopicController extends Controller
{
    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTopic $request): RedirectResponse
    {
        // the topic, un-sticking the others when it's pinned, and a member's first post happen together, or not at all
        $topic = DB::transaction(function () use ($request): Topic {
            $topic = Topic::create($request->validated());

            if ($topic->sticky) {
                $topic->unstickOtherTopicsInSection();
            }

            // If the user is not the section moderator, create an initial post
            if (! $request->user()->canModerate($topic->section)) {
                Post::create([
                    'title' => $topic->title,
                    'text' => $topic->intro,
                    'time' => now(),
                    'user_id' => $request->user()->id,
                    'topic_id' => $topic->id,
                ]);
            }

            return $topic;
        });

        return redirect()->route('section.show', ['section' => $topic->section_id]);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Topic $topic): View
    {
        $posts = $topic->reversedPosts()->with('author');

        $readonly = ! ($request->user()->can('reply', $topic));

        // is this topic anonymous to the logged in user?
        $anonymous = ! ($request->user()->can('viewDetails', $topic));

        // get the previously read progress so we can indicate this in the view
        $readProgress = ViewHelper::getReadProgress($request->user(), $topic);

        // topicStatus and updateReadProgress both need it
        $topic->loadLatestPostTime();

        // get the subscription status
        $unsubscribed = ! ViewHelper::topicStatus($request->user(), $topic)->isSubscribed();

        ViewHelper::updateReadProgress($request->user(), $topic);

        ActivityHelper::recordActivity($request->user(), 'Reading', $topic->title, route('topic.show', ['topic' => $topic->id]));

        // if replying then include a copy of what we are replying to
        $replyingTo = null;
        if ($request->reply && $topic->most_recent_post) {
            $replyingTo['text'] = $topic->most_recent_post->text;
            if ($topic->secret) {
                $replyingTo['username'] = null;
            } else {
                $replyingTo['username'] = $topic->most_recent_post->author->username;
            }
        }

        $breadcrumbs = BreadcrumbHelper::breadcrumbForTopic($topic);

        return view(
            'nexus.topics.index',
            compact(
                'topic',
                'posts',
                'readonly',
                'readProgress',
                'breadcrumbs',
                'unsubscribed',
                'replyingTo',
                'anonymous',
            )
        );
    }

    /**
     * Update the topic
     */
    public function update(UpdateTopic $request, Topic $topic): RedirectResponse
    {
        $topicDetails = $request->fields();

        // saving the topic and un-sticking the others happen together, or not at all
        DB::transaction(function () use ($topic, $topicDetails): void {
            $topic->update($topicDetails);

            if ($topicDetails['sticky'] ?? false) {
                $topic->unstickOtherTopicsInSection();
            }
        });

        return redirect()->route('section.show', ['section' => $topic->section_id]);
    }

    /**
     * Move the topic to another section, and show it there.
     */
    public function move(MoveTopic $request, Topic $topic): RedirectResponse
    {
        $from = $topic->section;
        $topic->update(['section_id' => $request->fields()['section_id']]);

        FlashHelper::showAlert("Moved **{$topic->title}** here from **{$from->title}**.", 'success');

        return redirect()->route('section.show', ['section' => $topic->section_id]);
    }

    /**
     * destroy the topic
     */
    public function destroy(DestroyTopic $request, Topic $topic): RedirectResponse
    {
        $section_id = $topic->section->id;
        $topic->delete();

        return redirect()->route('section.show', ['section' => $section_id]);
    }

    /**
     * updateSubscription
     * toggles a users subscription to the topic
     */
    public function updateSubscription(SubscribeTopic $request, Topic $topic): RedirectResponse
    {
        $input = $request->validated();
        if ($input['command'] === 'subscribe') {
            ViewHelper::subscribeToTopic($request->user(), $topic);
            $message = '**Subscribed!** _Catch-up_ will return you here when new comments are added.';
        } else {
            ViewHelper::unsubscribeFromTopic($request->user(), $topic);
            $message = '**Unsubscribed!** New comments here will be hidden from _Catch-up_.';
        }

        FlashHelper::showAlert($message, 'success');

        return redirect()->route('topic.show', ['topic' => $topic->id]);
    }

    /**
     * markAllSubscribedTopicsAsRead
     *
     * update the latest read time for each subscribed topic
     */
    public function markAllSubscribedTopicsAsRead(Request $request): RedirectResponse
    {
        ViewHelper::catchUpCatchUp($request->user());

        $message = '**Success!** all subscribed topics are now marked as read';
        FlashHelper::showAlert($message, 'success');
        $home = Section::home() ?? abort(404);

        return redirect()->route('section.show', ['section' => $home->id]);
    }
}
