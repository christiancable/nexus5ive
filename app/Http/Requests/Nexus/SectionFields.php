<?php

namespace App\Http\Requests\Nexus;

use Illuminate\Validation\Rule;

/**
 * The section panel's fields, shared by creating a section (#708) and editing one (#709), so both check
 * them the same way and say the same thing when they are wrong.
 *
 * Each request names its fields its own way: creating posts plain names, editing posts them under the
 * record's own path. The request passes a callable that turns a field's name into its key.
 */
trait SectionFields
{
    /**
     * @param  callable(string): string  $key
     * @return array<string, mixed>
     */
    protected function sectionFieldRules(callable $key, bool $withModerator, bool $withOrder): array
    {
        $rules = [
            $key('title') => 'required|string|max:255',
            $key('intro') => 'nullable|string',
            $key('allow_user_topics') => 'nullable|boolean',
        ];

        if ($withModerator) {
            // only an existing member with a verified email can look after a section
            $rules[$key('moderator')] = [
                'required',
                'string',
                Rule::exists('users', 'username')->whereNotNull('email_verified_at')->whereNull('deleted_at'),
            ];
        }

        if ($withOrder) {
            $rules[$key('weight')] = 'required|integer|min:0';
        }

        return $rules;
    }

    /**
     * @param  callable(string): string  $key
     * @return array<string, string>
     */
    protected function sectionFieldMessages(callable $key): array
    {
        return [
            $key('title').'.required' => 'Give the section a title.',
            $key('title').'.max' => 'Keep the title to 255 characters or fewer.',
            $key('moderator').'.required' => 'Choose who moderates this section.',
            $key('moderator').'.exists' => 'Choose an existing member with a verified email address.',
            $key('weight').'.required' => 'Give the section an order: 0 or more.',
            $key('weight').'.integer' => 'Order must be a whole number.',
            $key('weight').'.min' => 'Order can\'t be below 0.',
        ];
    }
}
