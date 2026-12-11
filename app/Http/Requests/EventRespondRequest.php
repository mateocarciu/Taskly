<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class EventRespondRequest extends FormRequest
{
    /**
     * The response comes from the URI segment, so it is merged into the input to be validated.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'response' => $this->route('response'),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'response' => ['required', 'in:accepted,declined'],
        ];
    }
}
