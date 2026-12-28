<?php

namespace App\Http\Requests\Nexus;

use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePost extends FormRequest
{
    use InlineEditForm;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $post = $this->route('post');

        return $post instanceof Post && $this->user()->can('update', $post);
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            $this->field('text') => 'required',
            $this->field('title') => 'nullable',
        ];
    }

    public function messages(): array
    {
        return [
            $this->field('text').'.required' => 'Posts cannot be empty',
        ];
    }

    protected function routeParameter(): string
    {
        return 'post';
    }

    protected function fieldPath(int|string $id): string
    {
        return "form.{$id}";
    }

    protected function errorBagName(int|string $id): string
    {
        return "postUpdate{$id}";
    }
}
