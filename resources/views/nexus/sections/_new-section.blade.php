{{--
    Adding a section (#708): a full-width "Add new section" button after the topics and before the sections
    already inside, shown only with the
    page's Edit switch on, opens the section editor's fields (#709) for a section that doesn't exist yet.
    It matches "Start new topic" above the topics: one look for both ways of adding something.
    The button steps aside while the panel is open (confirmToggles.js). After a rejected save the panel comes
    back open, with what was typed and each error beside its field, whatever the Edit switch says.
    The settings are folded away as in New topic (<x-settings-fold>), and open by themselves for an error in one.

    section:             the section the new one goes in
    potentialModerators: [id => username] of verified members, suggested in the Moderator box
--}}
@php
    $createErrors = $errors->getBag('sectionCreate');
    $open = $createErrors->any();
    $fieldError = fn (string $name) => $createErrors->first($name) ?: null;
    $titleError = $fieldError('title');
    $moderatorError = $fieldError('moderator');
@endphp
<div @class(['cog-menu', 'd-none' => ! $open]) data-test="new-section">
    <button type="button" @class(['btn btn-outline-primary btn-add-bar w-100 py-3 mb-3', 'd-none' => $open]) data-confirm-toggle
        data-bs-toggle="collapse" data-bs-target="#new-section" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="new-section"
        data-test="new-section-button">
        <x-heroicon-s-plus class="icon_mini me-1" aria-hidden="true" />Add new section
    </button>

    <div @class(['collapse', 'show' => $open]) id="new-section">
        <form action="{{ route('section.store') }}" method="POST" class="card border-primary mb-3" data-test="new-section-form">
            @csrf
            <input type="hidden" name="parent_id" value="{{ $section->id }}">

            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-semibold mb-0">New section in {{ $section->title }}</h2>
                <button type="button" class="btn-close" data-bs-toggle="collapse" data-bs-target="#new-section" aria-label="Close"></button>
            </div>

            <div class="card-body">
                @if ($createErrors->has('parent_id'))
                    <div class="alert alert-danger" role="alert">{{ $createErrors->first('parent_id') }}</div>
                @endif

                <div class="mb-3">
                    <label class="form-label fw-semibold" for="new-section-title">Title</label>
                    <input type="text" name="title" id="new-section-title" value="{{ old('title') }}" data-autofocus
                        @class(['form-control', 'is-invalid' => $titleError])
                        @if ($titleError) aria-describedby="new-section-title-error" @endif>
                    @if ($titleError)
                        <div id="new-section-title-error" class="invalid-feedback">{{ $titleError }}</div>
                    @endif
                </div>

                @livewire('intro-editor', [
                    'name' => 'intro',
                    'inputId' => 'new-section-intro',
                    'hint' => 'Shown under the title.',
                    'value' => old('intro'),
                    'error' => $fieldError('intro'),
                ], key('new-section-intro'))

                <x-settings-fold id="new-section-settings" label="Section settings" :bag="$createErrors"
                    :fields="['allow_user_topics', 'moderator', 'weight']">
                    <div class="row g-4">
                        <div class="col-md-7">
                            <div class="form-check form-switch mb-3">
                                <input type="hidden" name="allow_user_topics" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" value="1" name="allow_user_topics"
                                    id="new-section-allow_user_topics" aria-describedby="new-section-allow_user_topics-help"
                                    @checked(old('allow_user_topics'))>
                                <label class="form-check-label fw-semibold" for="new-section-allow_user_topics">Members can start topics</label>
                                <div id="new-section-allow_user_topics-help" class="form-text text-body mt-0">
                                    On: anyone can start a topic here, and topics are listed by latest post.
                                    Off: only moderators start topics, in the order they set.
                                </div>
                            </div>

                            <label class="form-label fw-semibold" for="new-section-moderator">Moderator</label>
                            <input type="text" name="moderator" id="new-section-moderator" list="new-section-moderators" autocomplete="off" required
                                value="{{ old('moderator', Auth::user()->username) }}"
                                @class(['form-control', 'is-invalid' => $moderatorError])
                                aria-describedby="{{ $moderatorError ? 'new-section-moderator-error ' : '' }}new-section-moderator-help">
                            <datalist id="new-section-moderators">
                                @foreach ($potentialModerators ?? [] as $username)
                                    <option value="{{ $username }}"></option>
                                @endforeach
                            </datalist>
                            @if ($moderatorError)
                                <div id="new-section-moderator-error" class="invalid-feedback">{{ $moderatorError }}</div>
                            @endif
                            <div id="new-section-moderator-help" class="form-text text-body">
                                You, unless you choose someone else. Only members with a verified email can moderate.
                            </div>
                        </div>

                        <div class="col-md-5">
                            <x-order-input name="weight" id="new-section-weight"
                                :value="old('weight', $section->weightForNewSection())" :error="$fieldError('weight')" />
                        </div>
                    </div>
                </x-settings-fold>

                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary">Create section</button>
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#new-section" data-edit-cancel>Cancel</button>
                </div>
            </div>
        </form>
    </div>
</div>
