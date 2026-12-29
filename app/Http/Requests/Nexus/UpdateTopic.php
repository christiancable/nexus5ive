<?php

namespace App\Http\Requests\Nexus;

use App\Models\Topic;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTopic extends FormRequest
{
    use InlineEditForm;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $topic = $this->route('topic');

        return $topic instanceof Topic && $this->user()->can('update', $topic);
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            $this->field('id') => 'required|numeric|exists:topics,id',
            $this->field('title') => 'required',
            $this->field('intro') => 'required',
            $this->field('section_id') => 'required|numeric|exists:sections,id',
            $this->field('weight') => 'required|integer|min:0',
            $this->field('readonly') => 'required|boolean',
            $this->field('secret') => 'required|boolean',
            $this->field('sticky') => 'sometimes|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            $this->field('title').'.required' => 'Title is required. Think of this as the subject to be discussed',
            $this->field('intro').'.required' => 'Introduction is required. Give a brief introduction to your topic',
            $this->field('weight').'.integer' => 'Order must be a whole number.',
            $this->field('weight').'.min' => 'Order can\'t be below 0.',
        ];
    }

    protected function routeParameter(): string
    {
        return 'topic';
    }

    protected function fieldPath(int|string $id): string
    {
        return "topicUpdate{$id}";
    }

    protected function errorBagName(int|string $id): string
    {
        return "topicUpdate{$id}";
    }
}
