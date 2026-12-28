<?php

namespace App\Livewire;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Livewire\Component;

class ProfileMenu extends Component
{
    public $user;

    public $notificationCount = 0;

    public $commentsCount = 0;

    public $messagesCount = 0;

    public $sectionsCount = 0;

    public $unreadChats;

    public $pollingInterval = 5;

    public $reportsCount = 0;

    public function mount(Request $request): void
    {
        $this->pollingInterval = config('nexus.notification_check_interval');
        $this->user = $request->user();
        $this->unreadChats = collect();
        $this->fetchNotifications();
    }

    public function fetchNotifications(): void
    {
        $this->sectionsCount = $this->user->sections()->count();
        $this->commentsCount = $this->user->newCommentCount();
        $this->messagesCount = $this->user->unreadChatCount();
        $this->reportsCount = $this->user->openReportCount();
        $this->notificationCount = $this->commentsCount + $this->messagesCount + $this->reportsCount;
        $this->unreadChats = $this->user->unreadChats()->get();
    }

    public function render(): View
    {
        return view('livewire.profile-menu');
    }
}
