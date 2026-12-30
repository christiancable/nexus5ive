<?php

namespace App\Http\Requests\Nexus;

use App\Models\Section;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creating a section (#708) from the New section panel: the section editor's fields, for a section that
 * doesn't exist yet. Whoever moderates the section it goes in creates it, and chooses its moderator
 * (themselves to begin with) and its order, as they would when editing it.
 */
class StoreSection extends FormRequest
{
    use SectionFields;

    /**
     * The key to be used for the view error bag.
     *
     * @var string
     */
    protected $errorBag = 'sectionCreate';

    public function authorize(): bool
    {
        $parentSection = Section::find($this->input('parent_id'));

        // a missing parent is left to the validation rules, which report it on the form
        return $parentSection === null || $this->user()->can('create', $parentSection);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'parent_id' => 'required|integer|exists:sections,id',
            ...$this->sectionFieldRules(fn (string $name) => $name, withModerator: true, withOrder: true),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parent_id.required' => 'Choose the section to add it to.',
            'parent_id.exists' => 'That section no longer exists.',
            ...$this->sectionFieldMessages(fn (string $name) => $name),
        ];
    }
}
