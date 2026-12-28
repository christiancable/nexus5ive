<?php

namespace App\Livewire;

use App\Helpers\TreeHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The toolbar's Search menu: jump to a section or topic by name.
 *
 * The location tree (every section and topic) stays on the server: it is read from the cache
 * in matchedLocations() and only the matches are rendered. Nothing is rendered until the menu
 * is first opened ($loaded), because the menu is on every page and most pages never open it.
 */
class SearchMenu extends Component
{
    public string $searchTerm = '';

    public bool $showRecent = true;

    public bool $loaded = false;

    /**
     * Called when the menu is first opened.
     */
    public function load(): void
    {
        $this->loaded = true;
    }

    public function performSearch()
    {
        if (! empty($this->searchTerm)) {
            return redirect('/search/'.$this->searchTerm);
        }
    }

    /**
     * The sections and topics to list: recent ones only, if ticked, matching the search term
     * once it is three characters or more.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function matchedLocations(): Collection
    {
        if (! $this->loaded) {
            return collect();
        }

        $results = collect(TreeHelper::cached());

        if ($this->showRecent) {
            $results = $results->filter(fn (array $item) => $item['is_recent'] === true);
        }

        if (strlen($this->searchTerm) > 2) {
            $results = $results->filter(
                fn (array $item) => Str::contains($item['title'].' '.$item['intro'], $this->searchTerm, ignoreCase: true)
            );
        }

        return $results;
    }

    public function render(): View
    {
        return view('livewire.search-menu');
    }
}
