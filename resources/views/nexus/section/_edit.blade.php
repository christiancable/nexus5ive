{{--
    The section editor (#709): one panel, the same wherever it opens, from the section's own heading or its
    row in the parent section. Laid out like the edit topic panel: the words first, then the settings, folded
    away as in New topic (<x-settings-fold>), switches and the moderator on one side and Order on the other.
    Save changes saves those, folded or not.

    The moderator and the order are decided by whoever moderates the parent (an admin, for the home section's
    moderator), so they only show to someone who can change them. Under the divider are the bigger changes,
    each its own form and button: Move inside another section, and Archive (with a confirmation step).
    The home section can't be moved, reordered or archived.

    editedSection:       the section being edited
    potentialModerators: [id => username] of verified members, suggested in the Moderator box
    moveDestinations:    the sections this moderator can move things into (User::sectionsToMoveInto())
--}}
@php
    $user = Auth::user();
    $sectionId = $editedSection->id;
    $formName = 'section' . $sectionId;
    $field = fn (string $name) => 'form[' . $formName . '][' . $name . ']';
    $oldKey = fn (string $name) => 'form.' . $formName . '.' . $name;
    $moveName = 'sectionMove' . $sectionId;
    $id = $tabsId;
    $editErrors = $errors->getBag('sectionUpdate' . $sectionId);
    $fieldError = fn (string $name) => $editErrors->first($oldKey($name)) ?: null;
    $titleError = $fieldError('title');
    $moderatorError = $fieldError('moderator');
    $moveError = $editErrors->first($moveName . '.parent_id') ?: null;

    $canChangeModerator = $user->can('changeModerator', $editedSection);
    $canReorder = $user->can('reorder', $editedSection);
    $canDelete = $user->can('delete', $editedSection);
    $destinations = $editedSection->parent
        && $user->canModerate($editedSection->parent)
        ? $user->sectionsToMoveSectionInto($editedSection, $moveDestinations ?? null)
        : collect();

    if ($canDelete && ! isset($editedSection->topics_count, $editedSection->sections_count)) {
        $editedSection->loadCount(['topics', 'sections']);
    }
    $contents = $canDelete ? collect([
        $editedSection->topics_count ? trans_choice(':count topic|:count topics', $editedSection->topics_count) : null,
        $editedSection->sections_count ? trans_choice(':count section|:count sections', $editedSection->sections_count) : null,
    ])->filter()->join(' and ') : '';
    $settingsFields = array_map($oldKey, ['allow_user_topics', 'moderator', 'weight']);
    $allowsMemberTopics = (bool) old($oldKey('allow_user_topics'), $editedSection->allow_user_topics);
@endphp
<div class="card border-primary mb-3" data-test="section-edit-panel">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-1">
        <h2 class="h6 fw-semibold mb-0">Editing section: {{ $editedSection->title }}</h2>
        <small>Moderated by <x-profile-link :user="$editedSection->moderator" /></small>
    </div>

    <form action="{{ route('section.update', $editedSection) }}" method="POST" class="card-body" id="{{ $id }}-edit-form">
        @csrf
        @method('PATCH')
        <input type="hidden" name="id" value="{{ $sectionId }}">

        <div class="mb-3">
            <label class="form-label fw-semibold" for="{{ $formName }}-title">Title</label>
            <input type="text" name="{{ $field('title') }}" id="{{ $formName }}-title"
                value="{{ old($oldKey('title'), $editedSection->title) }}"
                @class(['form-control', 'is-invalid' => $titleError])
                @if ($titleError) aria-describedby="{{ $formName }}-title-error" @endif>
            @if ($titleError)
                <div id="{{ $formName }}-title-error" class="invalid-feedback">{{ $titleError }}</div>
            @endif
        </div>

        @livewire('intro-editor', [
            'name' => $field('intro'),
            'inputId' => $formName . '-intro',
            'hint' => 'Shown under the title.',
            'value' => old($oldKey('intro'), $editedSection->intro),
            'error' => $fieldError('intro'),
        ], key($formName . '-intro'))

        <x-settings-fold id="{{ $id }}-settings" label="Section settings" :bag="$editErrors" :fields="$settingsFields">
            <div class="row g-4">
                <div @class(['col-md-7' => $canReorder, 'col-12' => ! $canReorder])>
                    <div class="form-check form-switch mb-3">
                        <input type="hidden" name="{{ $field('allow_user_topics') }}" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" value="1"
                            name="{{ $field('allow_user_topics') }}" id="{{ $formName }}-allow_user_topics"
                            aria-describedby="{{ $formName }}-allow_user_topics-help" @checked($allowsMemberTopics)>
                        <label class="form-check-label fw-semibold" for="{{ $formName }}-allow_user_topics">Members can start topics</label>
                        <div id="{{ $formName }}-allow_user_topics-help" class="form-text text-body mt-0">
                            Anyone can start a topic here. Topics are listed by latest post, and moderators can pin them.
                            Off: only moderators start topics, in the order they set.
                        </div>
                    </div>

                    @if ($canChangeModerator)
                        <label class="form-label fw-semibold" for="{{ $formName }}-moderator">Moderator</label>
                        <input type="text" name="{{ $field('moderator') }}" id="{{ $formName }}-moderator"
                            list="{{ $formName }}-moderators" autocomplete="off" required
                            value="{{ old($oldKey('moderator'), $editedSection->moderator?->username) }}"
                            @class(['form-control', 'is-invalid' => $moderatorError])
                            aria-describedby="{{ $moderatorError ? $formName . '-moderator-error ' : '' }}{{ $formName }}-moderator-help">
                        <datalist id="{{ $formName }}-moderators">
                            @foreach ($potentialModerators ?? [] as $username)
                                <option value="{{ $username }}"></option>
                            @endforeach
                        </datalist>
                        @if ($moderatorError)
                            <div id="{{ $formName }}-moderator-error" class="invalid-feedback">{{ $moderatorError }}</div>
                        @endif
                        <div id="{{ $formName }}-moderator-help" class="form-text text-body">
                            Start typing a name: only members with a verified email can moderate.
                            The moderator can edit, move and archive everything in this section.
                        </div>
                    @endif
                </div>

                @if ($canReorder)
                    <div class="col-md-5">
                        <x-order-input :name="$field('weight')" id="{{ $formName }}-weight"
                            :value="old($oldKey('weight'), $editedSection->weight ?? 0)" :error="$fieldError('weight')" />
                    </div>
                @endif
            </div>
        </x-settings-fold>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary">Save changes</button>
            <button type="button" class="btn btn-outline-primary" data-edit-cancel="{{ $id }}-tab-edit">Cancel</button>
        </div>
    </form>

    @if ($destinations->isNotEmpty() || $canDelete)
        <div class="card-footer">
            <div class="d-flex flex-wrap justify-content-between align-items-end gap-3">
                @if ($destinations->isNotEmpty())
                    <form action="{{ route('section.move', $editedSection) }}" method="POST" class="d-flex flex-wrap align-items-end gap-2"
                        data-test="section-move-form">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label class="form-label small fw-semibold mb-1" for="{{ $moveName }}-parent">Move inside</label>
                            <select name="{{ $moveName }}[parent_id]" id="{{ $moveName }}-parent"
                                @class(['form-select form-select-sm', 'is-invalid' => $moveError])
                                aria-describedby="{{ $moveError ? $moveName . '-parent-error ' : '' }}{{ $moveName }}-parent-help">
                                @foreach ($destinations as $destination)
                                    <option value="{{ $destination->id }}" @selected(old($moveName . '.parent_id') == $destination->id)>{{ $destination->title }}</option>
                                @endforeach
                            </select>
                            @if ($moveError)
                                <div id="{{ $moveName }}-parent-error" class="invalid-feedback">{{ $moveError }}</div>
                            @endif
                        </div>
                        <button type="submit" class="btn btn-sm btn-outline-primary">
                            <x-heroicon-s-arrow-right class="icon_mini me-1" aria-hidden="true" />Move
                        </button>
                        <div id="{{ $moveName }}-parent-help" class="form-text text-body w-100 mt-0">
                            Now inside {{ $editedSection->parent->title }}. Everything in it moves too.
                        </div>
                    </form>
                @endif

                @if ($canDelete)
                    {{-- steps aside while its confirmation is open, so there's only one Archive button (confirmToggles.js) --}}
                    <button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-bs-toggle="collapse" data-confirm-toggle
                        data-bs-target="#{{ $id }}-archive" aria-expanded="false" aria-controls="{{ $id }}-archive">
                        <x-heroicon-s-archive-box-arrow-down class="icon_mini me-1" aria-hidden="true" />Archive&hellip;
                    </button>
                @endif
            </div>

            @if ($canDelete)
                <div class="collapse" id="{{ $id }}-archive">
                    <form action="{{ route('section.destroy', $editedSection) }}" method="POST" class="alert alert-warning mt-3 mb-1"
                        aria-label="Archive this section" data-test="section-archive-confirm">
                        @csrf
                        @method('DELETE')
                        <p class="mb-2">
                            <strong>Archive &ldquo;{{ $editedSection->title }}&rdquo;?</strong>
                            It disappears from {{ $editedSection->parent->title }}{{ $contents ? ' with ' . $contents . ' inside it, and everything in those' : '' }}.
                            You can bring it all back from <a href="{{ route('archive.index') }}" class="alert-link">your archive</a>.
                        </p>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-sm btn-danger">Archive section</button>
                            <button type="button" class="btn btn-sm btn-link" data-bs-toggle="collapse"
                                data-bs-target="#{{ $id }}-archive">Keep it</button>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    @endif
</div>
