<?php

namespace App\Http\Requests\Nexus;

use App\Models\Section;
use App\Models\Topic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Moving a topic to another section: its own form and button under the edit topic panel (#704),
 * so saving a change to the words never moves a topic.
 *
 * Its errors go to the topic's edit form error bag, so the panel opens again to show them.
 */
class MoveTopic extends FormRequest
{
    use InlineEditForm;

    /**
     * The moderator must moderate both the topic's section and the one it's moving to.
     * Without a real destination, validation explains what's wrong.
     */
    public function authorize(): bool
    {
        /** @var Topic $topic */
        $topic = $this->editedRecord();
        $destination = Section::find($this->input($this->field('section_id')));

        if (! $destination) {
            return $this->user()->can('update', $topic);
        }

        return $this->user()->can('move', [$topic, $destination]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Topic $topic */
        $topic = $this->editedRecord();

        return [
            $this->field('section_id') => ['required', 'integer', 'exists:sections,id', Rule::notIn([$topic->section_id])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            $this->field('section_id').'.required' => 'Choose a section to move the topic to.',
            $this->field('section_id').'.exists' => 'That section no longer exists.',
            $this->field('section_id').'.not_in' => 'The topic is already in that section.',
        ];
    }

    protected function routeParameter(): string
    {
        return 'topic';
    }

    protected function fieldPath(int|string $id): string
    {
        return "topicMove{$id}";
    }

    protected function errorBagName(int|string $id): string
    {
        return "topicUpdate{$id}";
    }
}
