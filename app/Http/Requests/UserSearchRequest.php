<?php

namespace App\Http\Requests;

use App\Rules\AccessibleTeam;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UserSearchRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'cursor' => ['nullable', 'string'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id', new AccessibleTeam($this->user())],
            'outside_team_id' => ['nullable', 'integer', 'exists:teams,id', new AccessibleTeam($this->user())],
            'conversation_id' => ['nullable', 'integer', 'exists:conversations,id'],
            'exclude_self' => ['sometimes', 'boolean'],
        ];
    }
}
