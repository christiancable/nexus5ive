<?php

use App\Http\Controllers\Nexus\ActivityController;
use App\Http\Controllers\Nexus\ChatController;
use App\Http\Controllers\Nexus\CommentController;
use App\Http\Controllers\Nexus\ModeController;
use App\Http\Controllers\Nexus\PostController;
use App\Http\Controllers\Nexus\ReportController;
use App\Http\Controllers\Nexus\RestoreController;
use App\Http\Controllers\Nexus\SearchController;
use App\Http\Controllers\Nexus\SectionController;
use App\Http\Controllers\Nexus\TopicController;
use App\Http\Controllers\Nexus\UserController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';

// above default laravel stuff

Route::middleware(['auth', 'verified'])->group(function () {
    /* Admin */
    Route::middleware([EnsureUserIsAdmin::class])
        ->prefix('admin')
        ->group(function () {
            Route::resource('theme', ModeController::class);
            Route::resource('reports', ReportController::class);
            // Route::get('reports', [ReportController::class, 'index']);
        });

    /* Sections */
    Route::get('/', [SectionController::class, 'index'])->name('dashboard');
    Route::get('/home', [SectionController::class, 'index']);
    Route::get('leap', [SectionController::class, 'leap'])->name('leap');
    Route::get('/section/latest', [SectionController::class, 'latest'])->name('latest');
    Route::patch('section/{section}/move', [SectionController::class, 'move'])->name('section.move');
    Route::resource('section', SectionController::class);

    /* Topics */
    Route::delete('topic/{topic}', [TopicController::class, 'destroy']);
    Route::post('/topic/{topic}/subscribe', [TopicController::class, 'updateSubscription'])
        ->name('topic.updateSubscription');
    Route::patch('topic/{topic}/move', [TopicController::class, 'move'])->name('topic.move');
    Route::resource('topic', TopicController::class);

    /* Users */
    Route::resource('users', UserController::class);

    /* Comments */
    Route::delete('comments', [CommentController::class, 'destroyAll']);
    Route::delete('comments/{comment}', [CommentController::class, 'destroy']);
    Route::resource('comments', CommentController::class);

    /* Posts */
    Route::delete('posts/{post}', [PostController::class, 'destroy'])->name('posts.destroy');
    Route::get('posts/{post}/report', [PostController::class, 'report'])->name('report');

    /* moderation and reporting - all users can report */
    Route::post('report/{type}/{id}', [ReportController::class, 'store'])->name('report.store');

    /* messages */
    Route::get('chat/{user?}', [ChatController::class, 'index'])->name('chat.index');

    /* Search */
    Route::get('search', [SearchController::class, 'index'])->name('search.index');
    Route::get('search/{text}', [SearchController::class, 'find'])->name('search.find');
    Route::post('search', [SearchController::class, 'submitSearch'])->name('search.submit');

    /* misc */
    Route::get('updateSubscriptions', [TopicController::class, 'markAllSubscribedTopicsAsRead'])->name('topic.markAllRead');
    Route::resource('here', ActivityController::class);

    // restore
    Route::resource('archive', RestoreController::class);
    Route::post('archive/section/{section}', [RestoreController::class, 'section'])
        ->name('archive.section');
    Route::post('archive/topic/{topic}', [RestoreController::class, 'topic'])
        ->name('archive.topic');
});
