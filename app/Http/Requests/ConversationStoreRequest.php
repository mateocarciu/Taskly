<?php

namespace App\Http\Requests;

use App\Rules\UsersBelongToTeam;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ConversationStoreRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $channelTeamId = $this->input('type') === 'channel' ? ($this->integer('team_id') ?: null) : null;

        return [
            'type' => ['required', Rule::in(['channel', 'direct', 'group'])],
            'name' => ['nullable', 'string', 'max:100', 'required_if:type,channel,group'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_private' => ['sometimes', 'boolean'],
            'team_id' => ['nullable', 'integer', 'required_if:type,channel', 'exists:teams,id'],
            'user_ids' => ['nullable', 'array', 'required_if:type,direct,group', new UsersBelongToTeam($channelTeamId)],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id', Rule::notIn([$this->user()?->id])],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $type = $this->input('type');
                $userIds = $this->input('user_ids', []);

                if ($type === 'direct' && (! is_array($userIds) || count($userIds) !== 1)) {
                    $validator->errors()->add('user_ids', 'Direct conversations require selecting exactly one colleague.');
                }

                if ($type === 'channel') {
                    $teamId = $this->integer('team_id');
                    if ($teamId && ! $this->user()?->canAccessTeam($teamId)) {
                        $validator->errors()->add('team_id', 'You do not have access to the selected team.');
                    }
                }
            },
        ];
    }
}
