<?php

namespace App\Http\Requests\Nexus;

use App\Models\Section;
use App\Models\Topic;
use Illuminate\Foundation\Http\FormRequest;

class StoreTopic extends FormRequest
{
    /**
     * The key to be used for the view error bag.
     *
     * @var string
     */
    protected $errorBag = 'topicCreate';

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $section = Section::findOrFail($this->input('section_id'));

        return $section && $this->user()->can('create', [Topic::class, $section]);

    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'title' => 'required',
            'intro' => 'required',
            'section_id' => 'required|numeric|exists:sections,id',
            'weight' => 'nullable|integer|min:0',
            'secret' => 'nullable|boolean',
            'readonly' => 'nullable|boolean',
            'sticky' => 'nullable|boolean',
        ];
    }

    /**
     * Get the validated data from the request.
     * Forces default values for non-moderators.
     *
     * @param  string|null  $key
     * @param  mixed  $default
     */
    public function validated($key = null, $default = null): mixed
    {
        $validated = parent::validated($key, $default);

        // If returning a specific key, return as-is
        if ($key !== null) {
            return $validated;
        }

        $section = Section::findOrFail($this->input('section_id'));

        // Nothing is pinned in sections that don't allow it
        if (! $section->allowsPinnedTopics()) {
            $validated['sticky'] = false;
        }

        // Force default values for non-moderators
        if (! $this->user()->canModerate($section)) {
            $validated['secret'] = 0;
            $validated['readonly'] = 0;
            $validated['weight'] = 0;
            $validated['sticky'] = false;
        }

        return $validated;
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Give the topic a title: the subject to be discussed.',
            'intro.required' => 'Write a short introduction to say what the topic is about.',
            'weight.integer' => 'Order must be a whole number.',
            'weight.min' => 'Order can\'t be below 0.',
        ];
    }
}
