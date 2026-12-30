<?php

namespace App\Http\Controllers\Nexus;

use App\Enums\TopicReadStatus;
use App\Helpers\ActivityHelper;
use App\Helpers\BreadcrumbHelper;
use App\Helpers\FlashHelper;
use App\Helpers\TopicHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nexus\MoveSection;
use App\Http\Requests\Nexus\StoreSection;
use App\Http\Requests\Nexus\UpdateSection;
use App\Models\Section;
use App\Models\User;
use App\Models\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SectionController extends Controller
{
    /**
     * Creates a section inside another, from the New section panel (#708), and opens it.
     */
    public function store(StoreSection $request): RedirectResponse
    {
        $fields = $request->validated();

        $section = Section::create([
            'parent_id' => (int) $fields['parent_id'],
            'title' => $fields['title'],
            'intro' => $fields['intro'] ?? null,
            'allow_user_topics' => (bool) ($fields['allow_user_topics'] ?? false),
            'user_id' => User::idOfVerifiedMember($fields['moderator']),
            'weight' => (int) $fields['weight'],
        ]);

        return redirect()->route('section.show', ['section' => $section->id]);
    }

    /**
     * Display the index of sections which in this case is our BBS home
     */
    public function index(Request $request): RedirectResponse
    {
        $section = Section::home() ?? abort(404);

        return redirect(route('section.show', ['section' => $section->id]));
    }

    /**
     * Display the specified resource.
     *
     * @param  Section  $section  optional
     */
    public function show(Request $request, Section $section): \Illuminate\View\View
    {
        // lazy eager load relationships (except topics, which we paginate separately)
        $section->load(
            'moderator:id,username',
            'sections.moderator:id,username',
            'sections.sections'
        );

        // Load topics with pagination, ordered appropriately
        // Note: topics() relationship already handles sticky and time/weight ordering
        $topicsQuery = $section->topics()->with('most_recent_post.author:id,username');

        $topics = $topicsQuery->paginate(config('nexus.topic_pagination'));

        // load some counts too
        $section->loadCount('sections');

        ActivityHelper::recordActivity($request->user(), 'Browsing', $section->title, route('section.show', ['section' => $section->id]));

        // if the user can moderate the section then they could potentially update subsections
        // moderators and admins can edit this section's topics and sub sections, and move them elsewhere
        if ($request->user()->canModerate($section)) {
            $potentialModerators = User::verified()->orderBy('username')->get(['id', 'username'])->pluck('username', 'id')->toArray();
            $moveDestinations = $request->user()->sectionsToMoveInto();
        } else {
            $potentialModerators = [];
            $moveDestinations = collect();
        }
        $moderatedSections = $moveDestinations->pluck('title', 'id')->toArray();
        $breadcrumbs = BreadcrumbHelper::breadcrumbForSection($section);

        return view('nexus.sections.index', compact('section', 'topics', 'breadcrumbs', 'potentialModerators', 'moderatedSections', 'moveDestinations'));
    }

    /**
     * Saves the section editor. The moderator and order only come through for someone allowed to change them
     * (see UpdateSection); moving has its own action.
     */
    public function update(UpdateSection $request, Section $section): RedirectResponse
    {
        $fields = $request->fields();

        $section->fill([
            'title' => $fields['title'],
            'intro' => $fields['intro'] ?? null,
            'allow_user_topics' => (bool) ($fields['allow_user_topics'] ?? false),
        ]);

        if (array_key_exists('moderator', $fields)) {
            $section->user_id = User::idOfVerifiedMember($fields['moderator']);
        }

        if (array_key_exists('weight', $fields)) {
            $section->weight = (int) $fields['weight'];
        }

        $section->save();

        return redirect()->route('section.show', ['section' => $section->id]);
    }

    /**
     * Moves a section, and everything inside it, into another section.
     */
    public function move(MoveSection $request, Section $section): RedirectResponse
    {
        $from = $section->parent;
        $section->update(['parent_id' => (int) $request->fields()['parent_id']]);

        FlashHelper::showAlert("Moved **{$section->title}** here from **{$from?->title}**.", 'success');

        return redirect()->route('section.show', ['section' => $section->parent_id]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Section $section): RedirectResponse
    {
        if ($request->user()->cannot('delete', $section)) {
            abort(403);
        }

        $parent_id = $section->parent_id;

        // the deleting user takes the section into their archive
        $section->user_id = $request->user()->id;
        $section->save();

        $section->delete();

        return redirect()->route('section.show', ['section' => $parent_id]);
    }

    /**
     * Shows the Latest Posts screen
     */
    public function latest(Request $request): \Illuminate\View\View
    {
        $heading = 'Latest Posts';
        $topics = TopicHelper::recentTopics();
        $breadcrumbs = BreadcrumbHelper::breadcrumbForUtility($heading);

        ActivityHelper::recordActivity($request->user(), 'Viewing', 'Latest posts', route('latest'));

        return view('nexus.topics.unread', compact('topics', 'breadcrumbs'));
    }

    /**
     * redirects a visitor to a section with an updated topic
     */
    public function leap(Request $request): RedirectResponse
    {
        $views = View::subscribed()
            ->with(['topic' => fn ($query) => $query->withLatestPostTime()])
            ->where('user_id', $request->user()->id)
            ->get();

        $updatedView = $views->first(fn (View $view) => $view->topic !== null
            && TopicReadStatus::for($view, $view->topic->most_recent_post_time) === TopicReadStatus::NewPosts);

        if ($updatedView != null) {
            $destinationTopic = $updatedView->topic;

            // set alert
            $topicURL = route('topic.show', ['topic' => $destinationTopic->id]);
            // force the url to be relative so we don't later make this open in the new window
            $topicURL = str_replace(url('/'), '', $topicURL);
            $topicTitle = $destinationTopic->title;
            $subscribeAllURL = route('topic.markAllRead');
            $subscribeAllURL = str_replace(url('/'), '', $subscribeAllURL);
            $message = <<< Markdown
People have been talking! New posts found in **[$topicTitle]($topicURL)**

Seeing too many old topics then **[mark all subscribed topics as read]($subscribeAllURL)**
Markdown;
            FlashHelper::showAlert($message, 'success');

            // redirect to the parent section of the unread topic
            return redirect()->route('section.show', ['section' => $destinationTopic->section->id]);
        } else {
            // set alert
            $message = 'No updated topics found. Why not start a new conversation or read more sections?';
            FlashHelper::showAlert($message, 'warning');

            $home = Section::home() ?? abort(404);

            return redirect()->route('section.show', ['section' => $home->id]);
        }
    }
}
