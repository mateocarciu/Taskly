<?php

namespace App\Http\Requests;

use App\Models\Conversation;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

class MessageStoreRequest extends FormRequest
{
    /**
     * File types allowed as chat attachments. Both the detected content type and the
     * client extension must be in this list, so active content (html, svg, xml, js...)
     * can never be uploaded.
     *
     * @var list<string>
     */
    public const ATTACHMENT_TYPES = [
        'png', 'jpg', 'jpeg', 'gif', 'webp',
        'pdf',
        'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods',
        'txt', 'csv', 'md',
        'zip',
    ];

    /**
     * 50 MB.
     */
    public const ATTACHMENT_MAX_KB = 51200;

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
            'body' => ['nullable', 'string', 'max:10000'],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('messages', 'id')
                    ->where('conversation_id', $conversation?->id)
                    ->whereNull('deleted_at'),
            ],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => [
                'file',
                File::types(self::ATTACHMENT_TYPES)
                    ->extensions(self::ATTACHMENT_TYPES)
                    ->max(self::ATTACHMENT_MAX_KB),
            ],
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
                $body = trim((string) $this->input('body', ''));
                $attachments = $this->file('attachments', []);

                if ($body === '' && empty($attachments)) {
                    $validator->errors()->add('body', 'A message must contain text or at least one attachment.');
                }
            },
        ];
    }
}
