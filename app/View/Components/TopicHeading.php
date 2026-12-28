<?php

namespace App\View\Components;

use App\Enums\TopicReadStatus;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class TopicHeading extends Component
{
    public string $icon;

    public string $textClass;

    /**
     * Create a new component instance.
     */
    public function __construct(
        public string $title,
        public string $link,
        public TopicReadStatus $status,
    ) {
        [$this->icon, $this->textClass] = match ($status) {
            TopicReadStatus::Unsubscribed => ['unsubscribed', 'text-muted'],
            TopicReadStatus::NewPosts => ['new_posts', 'text-danger'],
            TopicReadStatus::NeverRead => ['never_read', 'text-success'],
            TopicReadStatus::Read => ['default', 'text-primary'],
        };
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.topic-heading');
    }
}
