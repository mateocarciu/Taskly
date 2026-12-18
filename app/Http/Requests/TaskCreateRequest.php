<?php

namespace App\Http\Requests;

use App\Models\Column;
use App\Rules\TeamMember;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TaskCreateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $teamId = $this->user()?->team_id;

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'due_date' => ['nullable', 'date'],
            'created_by' => ['nullable', 'integer', new TeamMember($teamId)],
            'assigned_to' => ['nullable', 'integer', new TeamMember($teamId)],
            'tag_ids' => [
                'sometimes',
                'array',
                Rule::exists('tags', 'id')->where(fn ($query) => $query->where('team_id', $teamId)),
            ],
            'column_id' => [
                'nullable',
                Rule::exists('columns', 'id')->where(fn ($query) => $query->where('team_id', $teamId)),
            ],
            'attachments' => ['sometimes', 'array'],
            'attachments.*' => ['file', 'mimes:pdf,png,jpeg,jpg', 'max:20480'],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $teamId = $this->user()?->team_id;

                if ($teamId && ! Column::query()->where('team_id', $teamId)->exists()) {
                    $validator->errors()->add('column_id', 'You need at least one column before creating a task.');
                }
            },
        ];
    }
}
