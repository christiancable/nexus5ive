<?php

namespace App\Http\Requests\Nexus;

use App\Models\Section;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Moving a section inside another one: its own form and button under the section editor (#709),
 * so saving a change to the words never moves a section. Everything inside it moves with it.
 *
 * Its errors go to the section editor's error bag, so the panel opens again to show them.
 */
class MoveSection extends FormRequest
{
    use InlineEditForm;

    /**
     * The moderator must moderate the section's parent and the section it's moving into.
     * When the destination isn't a real place it could go (missing, itself, or inside itself),
     * validation explains what's wrong instead.
     */
    public function authorize(): bool
    {
        /** @var Section $section */
        $section = $this->editedRecord();
        $destination = Section::find($this->input($this->field('parent_id')));

        if (! $destination || in_array($destination->id, $this->unreachable($section))) {
            return $section->parent !== null && $this->user()->canModerate($section->parent);
        }

        return $this->user()->can('move', [$section, $destination]);
    }

    /**
     * A section can't go inside itself or anything inside it.
     *
     * @return array<int, int>
     */
    private function unreachable(Section $section): array
    {
        return [$section->id, ...$section->allChildSections()->pluck('id')->all()];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Section $section */
        $section = $this->editedRecord();

        return [
            $this->field('parent_id') => [
                'required',
                'integer',
                'exists:sections,id',
                Rule::notIn([$section->parent_id]),
                Rule::notIn($this->unreachable($section)),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            $this->field('parent_id').'.required' => 'Choose a section to move it into.',
            $this->field('parent_id').'.exists' => 'That section no longer exists.',
            $this->field('parent_id').'.not_in' => 'Choose a section it isn\'t already in, and that isn\'t inside it.',
        ];
    }

    protected function routeParameter(): string
    {
        return 'section';
    }

    protected function fieldPath(int|string $id): string
    {
        return "sectionMove{$id}";
    }

    protected function errorBagName(int|string $id): string
    {
        return "sectionUpdate{$id}";
    }
}
