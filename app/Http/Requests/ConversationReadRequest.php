<?php

namespace App\Http\Requests;

use App\Models\Conversation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConversationReadRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $conversation = $this->route('conversation');

        return $conversation instanceof Conversation
            && ($this->user()?->can('view', $conversation) ?? false);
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
            // Deleted messages stay in the log as placeholders, so they can be the
            // newest one on screen: Rule::exists ignores the SoftDeletes scope.
            'message_id' => [
                'required',
                'integer',
                Rule::exists('messages', 'id')->where('conversation_id', $conversation?->id),
            ],
        ];
    }
}
