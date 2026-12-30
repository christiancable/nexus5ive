<?php

namespace App\Http\Requests\Nexus;

use App\Models\Section;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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

        $rules = [
            $this->field('title') => 'required|string|max:255',
            $this->field('intro') => 'nullable|string',
            $this->field('allow_user_topics') => 'nullable|boolean',
        ];

        if ($this->user()->can('changeModerator', $section)) {
            $rules[$this->field('moderator')] = [
                'required',
                'string',
                Rule::exists('users', 'username')->whereNotNull('email_verified_at')->whereNull('deleted_at'),
            ];
        }

        if ($this->user()->can('reorder', $section)) {
            $rules[$this->field('weight')] = 'required|integer|min:0';
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            $this->field('title').'.required' => 'Give the section a title.',
            $this->field('moderator').'.required' => 'Choose who moderates this section.',
            $this->field('moderator').'.exists' => 'Choose an existing member with a verified email address.',
            $this->field('weight').'.required' => 'Give the section an order: 0 or more.',
            $this->field('weight').'.integer' => 'Order must be a whole number.',
            $this->field('weight').'.min' => 'Order can\'t be below 0.',
        ];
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
