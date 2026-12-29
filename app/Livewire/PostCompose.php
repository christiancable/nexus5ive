<?php

namespace App\Livewire;

use App\Helpers\BoilerplateHelper;
use App\Helpers\MentionHelper;
use App\Helpers\NxCodeHelper;
use App\Http\Controllers\Nexus\TopicController;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

class PostCompose extends Component
{
    public $title = '';

    #[Validate('required')]
    public $text = '';

    public const TAB_COMPOSE = 'compose';

    public const TAB_PREVIEW = 'preview';

    public $postPreview = '';

    /**
     * Which tab is showing: TAB_COMPOSE or TAB_PREVIEW.
     */
    public string $tab = self::TAB_COMPOSE;

    public $topic;

    public $reply;

    public $help;

    /**
     * The post being edited, or null when writing a new post.
     */
    public ?Post $post = null;

    /**
     * The page the editor was opened on (with its ?page=), to return to after saving an edit.
     */
    #[Locked]
    public string $returnUrl = '';

    /**
     * Id of the delete form shown with a moderator's editor, or null for no Delete button.
     */
    #[Locked]
    public ?string $deleteForm = null;

    public function mount(): void
    {
        $this->help = BoilerplateHelper::formattingHelp();

        if ($this->isEditing()) {
            $this->title = $this->post->title ?? '';
            $this->text = $this->post->text ?? '';
            $this->returnUrl = request()->fullUrl();

            return;
        }

        if ($this->reply) {

            $re = '/(^)/m';
            $str = $this->reply['text'];
            $subst = '> ';
            $replyText = preg_replace($re, $subst, $str);

            $this->text = <<< MARKDOWN
            @{$this->reply['username']}
            $replyText


            MARKDOWN;
        }
    }

    public function render(): View
    {
        return view('livewire.post-compose');
    }

    public function isEditing(): bool
    {
        return $this->post !== null;
    }

    /**
     * Prefix for element ids, so each post's editor on a page has its own. The new-post editor has none.
     */
    public function idPrefix(): string
    {
        return $this->isEditing() ? "post-{$this->post->id}-" : '';
    }

    public function save(Request $request)
    {
        if ($this->isEditing()) {
            return $this->update($request);
        }

        if ($request->user()->cannot('create', [Post::class, $this->topic])) {
            abort(403);
        }
        $this->validate();

        // create the post
        $post = new Post($this->only('title', 'text'));
        $post->topic_id = $this->topic->id;
        $post->user_id = $request->user()->id;
        $post->popname = $request->user()->popname;
        $post->time = Carbon::now();
        $post->save();

        $request->user()->incrementTotalPosts();

        // scan post for mentions
        MentionHelper::makeMentions($post);

        $redirect = action([TopicController::class, 'show'], ['topic' => $post->topic_id]);

        if ($request->user()->viewLatestPostFirst) {
            // @todo this does not redirect as expected
            $redirect .= '#'.$post->id;
        }

        return redirect()->to($redirect);
    }

    /**
     * Saves changes to the post being edited, notifies anyone newly @mentioned,
     * and returns to the page the post was edited on.
     */
    private function update(Request $request)
    {
        if ($request->user()->cannot('update', $this->post)) {
            abort(403);
        }
        $this->validate();

        $previousText = $this->post->text ?? '';
        $this->post->update([
            'title' => $this->title,
            'text' => $this->text,
            'update_user_id' => $request->user()->id,
        ]);

        MentionHelper::makeMentions($this->post, $previousText);

        return redirect()->to($this->returnUrl);
    }

    /**
     * Abandons an edit: puts the post's own title and text back and asks the page to show the post again.
     */
    public function cancel(): void
    {
        $this->resetValidation();
        $this->title = $this->post->title ?? '';
        $this->text = $this->post->text ?? '';
        $this->tab = self::TAB_COMPOSE;
        $this->dispatch('post-edit-cancelled', postId: $this->post->id);
    }

    public function showCompose(): void
    {
        $this->tab = self::TAB_COMPOSE;
    }

    public function showPreview(): void
    {
        $this->postPreview = NxCodeHelper::nxDecode($this->text);
        $this->tab = self::TAB_PREVIEW;
    }
}
