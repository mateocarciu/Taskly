<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PresenceSnapshotRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_ids' => 'sometimes|array|max:100',
            'user_ids.*' => 'integer|distinct',
        ];
    }

    /**
     * The users whose last activity the client displays.
     *
     * @return list<int>
     */
    public function watchedIds(): array
    {
        return $this->safe()->collect('user_ids')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }
}
