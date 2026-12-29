<?php

namespace App\Http\Requests\Nexus;

use App\Enums\ReportStatus;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReport extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => [
                'required',
                Rule::enum(ReportStatus::class),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $requested = ReportStatus::tryFrom((string) $value);
                    $current = $this->route('report')->status;

                    if ($requested !== null && ! $current->canTransitionTo($requested)) {
                        $fail("A {$current->label()} report cannot be moved to {$requested->label()}.");
                    }
                },
            ],
            'moderator_note' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
