<?php

namespace App\Http\Requests;

use App\Models\Conversation;
use App\Rules\UsersBelongToTeam;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConversationParticipantStoreRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Conversation|null $conversation */
        $conversation = $this->route('conversation');

        return [
            // Channel members must belong to the channel's team; groups are company-wide.
            'user_ids' => ['required', 'array', 'min:1', new UsersBelongToTeam($conversation?->team_id)],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id', Rule::notIn([$this->user()?->id])],
        ];
    }
}
