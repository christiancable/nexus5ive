<?php

namespace App\Http\Requests\Nexus;

use App\Models\Theme;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUser extends FormRequest
{
    /**
     * The key to be used for the view error bag.
     *
     * @var string
     */
    protected $errorBag = 'userUpdate';

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $user instanceof User && $this->user()->can('update', $user);
    }

    /**
     * The fields a user can change on their own profile. Only these are saved, so fields
     * the form doesn't show, such as the username, can't be changed through it.
     *
     * Email isn't checked as an address, because some long-standing accounts have
     * emails that wouldn't pass, and they still need to save their profile.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'max:255', Rule::unique(User::class)->ignore($this->route('user'))],
            'password' => ['nullable', 'string', 'confirmed'],
            'popname' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'favouriteMovie' => ['nullable', 'string', 'max:255'],
            'favouriteMusic' => ['nullable', 'string', 'max:255'],
            'about' => ['nullable', 'string'],
            'private' => ['sometimes', 'boolean'],
            'viewLatestPostFirst' => ['sometimes', 'boolean'],
            'theme_id' => ['sometimes', 'integer', Rule::exists(Theme::class, 'id')],
        ];
    }
}
