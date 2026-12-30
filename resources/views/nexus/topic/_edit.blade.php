{{--
    Editing a topic in place (#704), opened by its cog. Laid out like New topic: the words first, then the
    settings, folded away as in New topic (<x-settings-fold>), switches on one side and Order on the other.
    Save changes saves those, folded or not.

    Under the divider are the bigger changes, each its own form and button, so fixing a typo never moves
    or archives a topic: Move to another section, and Archive (with a confirmation step).
    Anonymous is set when a topic starts and can't change, so it's shown here, not offered.

    topic:             the topic being edited
    moderatedSections: [id => title] of the sections the moderator can move topics into
--}}
@php
    $formName = 'topicUpdate' . $topic->id;
    $moveName = 'topicMove' . $topic->id;
    $id = 'topic-' . $topic->id;
    $editErrors = $errors->getBag('topicUpdate' . $topic->id);
    $fieldError = fn (string $field) => $editErrors->first($formName . '.' . $field) ?: null;
    $titleError = $fieldError('title');
    $moveError = $editErrors->first($moveName . '.section_id') ?: null;
    $moveDestinations = collect($moderatedSections ?? [])->except($topic->section_id);
    $settings = array_filter(['readonly', $topic->section->allowsPinnedTopics() ? 'sticky' : null]);
    $settingsFields = array_map(fn (string $field) => $formName . '.' . $field, ['readonly', 'sticky', 'weight']);
@endphp
<div class="card border-primary mb-3" data-test="topic-edit-panel">
    <div class="card-header">
        <h2 class="h6 fw-semibold mb-0">Editing topic: {{ $topic->title }}</h2>
    </div>

    <form action="{{ route('topic.update', $topic) }}" method="POST" class="card-body" id="{{ $id }}-edit-form">
        @csrf
        @method('PATCH')
        <input type="hidden" name="id" value="{{ $topic->id }}">
        <input type="hidden" name="{{ $formName }}[id]" value="{{ $topic->id }}">

        <div class="mb-3">
            <label class="form-label fw-semibold" for="{{ $formName }}-title">Title</label>
            <input type="text" name="{{ $formName }}[title]" id="{{ $formName }}-title"
                value="{{ old($formName . '.title', $topic->title) }}"
                @class(['form-control', 'is-invalid' => $titleError])
                @if ($titleError) aria-describedby="{{ $formName }}-title-error" @endif>
            @if ($titleError)
                <div id="{{ $formName }}-title-error" class="invalid-feedback">{{ $titleError }}</div>
            @endif
        </div>

        @livewire('intro-editor', [
            'name' => $formName . '[intro]',
            'inputId' => $formName . '-intro',
            'hint' => 'Shown under the title in the section.',
            'value' => old($formName . '.intro', $topic->intro),
            'error' => $fieldError('intro'),
        ], key($formName . '-intro'))

        <x-settings-fold id="{{ $id }}-settings" label="Topic settings" :bag="$editErrors"
            :fields="$settingsFields">
            <div class="row g-4">
                <div class="col-md-7">
                    @foreach ($settings as $setting)
                        <x-topic-setting :setting="$setting" :name="$formName . '[' . $setting . ']'" :id="$formName . '-' . $setting"
                            :checked="(bool) old($formName . '.' . $setting, $topic->$setting)" />
                    @endforeach
                    <p class="small mb-0" data-test="anonymous-status">
                        @if ($topic->secret)
                            <x-heroicon-s-eye-slash class="icon_mini me-1" aria-hidden="true" /><strong>Anonymous.</strong>
                            Posts in this topic don't show who wrote them.
                        @else
                            <x-heroicon-s-eye class="icon_mini me-1" aria-hidden="true" /><strong>Not anonymous.</strong>
                            Posts in this topic show who wrote them.
                        @endif
                        This was set when the topic started and can't change.
                    </p>
                </div>
                <div class="col-md-5">
                    <x-order-input name="{{ $formName }}[weight]" id="{{ $formName }}-weight"
                        :value="old($formName . '.weight', $topic->weight)" :error="$fieldError('weight')" />
                </div>
            </div>
        </x-settings-fold>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary">Save changes</button>
            <button type="button" class="btn btn-outline-primary" data-edit-cancel="{{ $id }}-tab-edit">Cancel</button>
        </div>
    </form>

    <div class="card-footer">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3">
            @if ($moveDestinations->isNotEmpty())
                <form action="{{ route('topic.move', $topic) }}" method="POST" class="d-flex flex-wrap align-items-end gap-2"
                    data-test="topic-move-form">
                    @csrf
                    @method('PATCH')
                    <div>
                        <label class="form-label small fw-semibold mb-1" for="{{ $moveName }}-section">Move to section</label>
                        <select name="{{ $moveName }}[section_id]" id="{{ $moveName }}-section"
                            @class(['form-select form-select-sm', 'is-invalid' => $moveError])
                            @if ($moveError) aria-describedby="{{ $moveName }}-section-error" @endif>
                            @foreach ($moveDestinations as $sectionId => $sectionTitle)
                                <option value="{{ $sectionId }}" @selected(old($moveName . '.section_id') == $sectionId)>{{ $sectionTitle }}</option>
                            @endforeach
                        </select>
                        @if ($moveError)
                            <div id="{{ $moveName }}-section-error" class="invalid-feedback">{{ $moveError }}</div>
                        @endif
                    </div>
                    <button type="submit" class="btn btn-sm btn-outline-primary">
                        <x-heroicon-s-arrow-right class="icon_mini me-1" aria-hidden="true" />Move
                    </button>
                </form>
            @endif

            {{-- steps aside while its confirmation is open, so there's only one Archive button (confirmToggles.js) --}}
            <button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-bs-toggle="collapse" data-confirm-toggle
                data-bs-target="#{{ $id }}-archive" aria-expanded="false" aria-controls="{{ $id }}-archive">
                <x-heroicon-s-archive-box-arrow-down class="icon_mini me-1" aria-hidden="true" />Archive&hellip;
            </button>
        </div>

        <div class="collapse" id="{{ $id }}-archive">
            <form action="{{ route('topic.destroy', $topic) }}" method="POST" class="alert alert-warning mt-3 mb-1" role="group"
                aria-label="Archive this topic">
                @csrf
                @method('DELETE')
                <p class="mb-2">
                    <strong>Archive &ldquo;{{ $topic->title }}&rdquo;?</strong>
                    It disappears from {{ $topic->section->title }} with all its posts.
                    You can bring it back from <a href="{{ route('archive.index') }}" class="alert-link">your archive</a>.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-sm btn-danger">Archive topic</button>
                    <button type="button" class="btn btn-sm btn-link" data-bs-toggle="collapse"
                        data-bs-target="#{{ $id }}-archive">Keep it</button>
                </div>
            </form>
        </div>
    </div>
</div>
