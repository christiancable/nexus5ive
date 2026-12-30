{{--
    Starting a topic: a full-width "Start new topic" button above the topics opens this panel in its place.
    The button steps aside while the panel is open (confirmToggles.js); "Add new section" (#708) looks the same.
    Moderators also get the topic settings, folded away: switches on one side, Order on the other.
    The panel (and the settings, if they were used) open by themselves when the form comes back with errors.

    section:     the section the topic goes in
    isModerator: whether to offer the topic settings
--}}
@php
    $createErrors = $errors->getBag('topicCreate');
    $open = $createErrors->any();
    $settingsOpen = $createErrors->hasAny(['weight', 'secret', 'readonly', 'sticky'])
        || old('secret') || old('readonly') || old('sticky') || old('weight');
    // Pinned is only offered where pinning exists: sections where members start topics (Section::allowsPinnedTopics())
    $settings = array_filter(['readonly', $section->allowsPinnedTopics() ? 'sticky' : null, 'secret']);
@endphp
<button type="button" @class(['btn btn-outline-primary btn-add-bar w-100 py-3 mb-4', 'd-none' => $open]) data-confirm-toggle
    data-bs-toggle="collapse" data-bs-target="#new-topic" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="new-topic"
    data-test="new-topic-button">
    <x-heroicon-s-pencil-square class="icon_mini me-1" aria-hidden="true" />Start new topic
</button>
<div @class(['collapse', 'show' => $open]) id="new-topic">
    <form action="{{ route('topic.store') }}" method="POST" class="card border-primary mb-4" data-test="new-topic-form">
        @csrf
        <input type="hidden" name="section_id" value="{{ $section->id }}">

        <div class="card-header d-flex justify-content-between align-items-center">
            <h2 class="h6 fw-semibold mb-0">New topic in {{ $section->title }}</h2>
            <button type="button" class="btn-close" data-bs-toggle="collapse" data-bs-target="#new-topic" aria-label="Close"></button>
        </div>

        <div class="card-body">
            <div class="mb-3">
                <label class="form-label fw-semibold" for="new-topic-title">Title</label>
                <input type="text" name="title" id="new-topic-title" value="{{ old('title') }}" data-autofocus
                    @class(['form-control', 'is-invalid' => $createErrors->has('title')])
                    @if ($createErrors->has('title')) aria-describedby="new-topic-title-error" @endif>
                @if ($createErrors->has('title'))
                    <div id="new-topic-title-error" class="invalid-feedback">{{ $createErrors->first('title') }}</div>
                @endif
            </div>

            @livewire('intro-editor', [
                'name' => 'intro',
                'inputId' => 'new-topic-intro',
                'hint' => 'Shown under the title in the section.',
                'value' => old('intro'),
                'error' => $createErrors->first('intro') ?: null,
            ], key('new-topic-intro'))

            @if ($isModerator)
                <p class="mb-2">
                    <button class="btn btn-link px-0" type="button" data-bs-toggle="collapse" data-bs-target="#new-topic-settings"
                        aria-expanded="{{ $settingsOpen ? 'true' : 'false' }}" aria-controls="new-topic-settings">
                        <x-heroicon-m-chevron-right @class(['icon_mini me-1 collapse-icon', 'rotate-90' => $settingsOpen]) aria-hidden="true" />Topic settings
                    </button>
                    <small>Moderators only</small>
                </p>
                <div @class(['collapse', 'show' => $settingsOpen]) id="new-topic-settings">
                    <div class="border rounded p-3 mb-3">
                        <div class="row g-4">
                            <fieldset class="col-md-7">
                                <legend class="visually-hidden">Topic settings</legend>
                                @foreach ($settings as $setting)
                                    <x-topic-setting :setting="$setting" :name="$setting" :id="'new-topic-'.$setting" :checked="(bool) old($setting)" />
                                @endforeach
                            </fieldset>
                            <div class="col-md-5">
                                <x-order-input name="weight" id="new-topic-weight" :value="old('weight', 0)"
                                    :error="$createErrors->first('weight') ?: null" />
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">Start topic</button>
                <button type="button" class="btn btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#new-topic" data-edit-cancel>Cancel</button>
            </div>
        </div>
    </form>
</div>
