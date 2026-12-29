<?php

namespace App\Http\Requests\Nexus;

use App\Models\Section;
use Illuminate\Foundation\Http\FormRequest;

class StoreSection extends FormRequest
{
    /**
     * The key to be used for the view error bag.
     *
     * @var string
     */
    protected $errorBag = 'sectionCreate';

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $parentSection = Section::find($this->input('parent_id'));

        // a missing parent is left to the validation rules, which report it on the form
        return $parentSection === null || $this->user()->can('create', $parentSection);
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'parent_id' => 'required|numeric|exists:sections,id',
            'title' => 'required',
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Section title required',
        ];
    }
}
