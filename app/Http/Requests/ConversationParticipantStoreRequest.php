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
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $conversation = $this->route('conversation');

        return $conversation instanceof Conversation
            && ($this->user()?->can('addParticipant', $conversation) ?? false);
    }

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
