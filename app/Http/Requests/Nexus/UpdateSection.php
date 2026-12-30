<?php

namespace App\Http\Requests\Nexus;

use App\Models\Section;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Saving the section editor (#709), the same panel wherever it opens: the section's own heading or its row
 * in the parent section.
 *
 * Anyone who can update the section edits its words and whether members can start topics. The moderator
 * and the order are decided from above, by whoever moderates the parent, so those fields are only read
 * from someone allowed to change them. Moving and archiving have their own forms.
 */
class UpdateSection extends FormRequest
{
    use InlineEditForm;
    use SectionFields;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->editedRecord());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Section $section */
        $section = $this->editedRecord();

        return $this->sectionFieldRules(
            $this->field(...),
            withModerator: $this->user()->can('changeModerator', $section),
            withOrder: $this->user()->can('reorder', $section),
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->sectionFieldMessages($this->field(...));
    }

    protected function routeParameter(): string
    {
        return 'section';
    }

    protected function fieldPath(int|string $id): string
    {
        return "form.section{$id}";
    }

    protected function errorBagName(int|string $id): string
    {
        return "sectionUpdate{$id}";
    }
}
