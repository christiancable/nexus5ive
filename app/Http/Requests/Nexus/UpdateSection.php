<?php

namespace App\Http\Requests\Nexus;

use App\Models\Section;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class UpdateSection extends FormRequest
{
    use InlineEditForm;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $section = $this->route('section');

        return $section instanceof Section && $this->user()->can('update', $section);
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = [
            $this->field('title') => 'required',
            $this->field('user_id') => 'required|numeric',
            $this->field('intro') => 'nullable',
            $this->field('parent_id') => 'numeric|nullable',
            $this->field('weight') => 'nullable|integer|min:0',
            $this->field('allow_user_topics') => 'nullable',
        ];

        /** @var Section $section */
        $section = $this->editedRecord();
        if (! $section->is_home) {
            // a section cannot be moved inside itself or one of its own sub sections
            $descendantsIDs = Arr::flatten($section->allChildSections()->pluck('id')->toArray());

            $rules[$this->field('parent_id')] = [
                'required',
                'numeric',
                'exists:sections,id',
                Rule::notIn($descendantsIDs),
                Rule::notIn([$section->id]),
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            $this->field('title').'.required' => 'Section Title is required',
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
