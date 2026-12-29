<?php

namespace App\Http\Controllers\Nexus;

use App\Http\Controllers\Controller;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PostController extends Controller
{
    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Post $post): RedirectResponse
    {
        if ($request->user()->cannot('delete', $post)) {
            abort(403);
        }

        // using forceDelete here because in this case we do not want a soft delete
        $post->forceDelete();

        return redirect()->route('topic.show', ['topic' => $post->topic_id]);
    }

    /**
     * flag a post for moderation
     */
    public function report(Request $request, Post $post): View
    {
        // for annoy topics can the reporter see details?
        $anonymous = ! ($request->user()->can('viewDetails', $post->topic));

        return view(
            'nexus.moderation.report.post',
            [
                'post' => $post,
                'anonymous' => $anonymous,
            ],
        );
    }
}
