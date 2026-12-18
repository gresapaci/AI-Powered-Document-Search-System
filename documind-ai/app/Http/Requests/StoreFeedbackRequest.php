<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // open to guests and signed-in users
    }

    protected function prepareForValidation(): void
    {
        $clean = function ($value) {
            if (! is_string($value)) {
                return $value;
            }

            // Strip markup and control characters; Vue also escapes on output.
            $value = strip_tags($value);
            $value = preg_replace('/[^\P{C}\n\t]/u', '', $value) ?? '';

            return trim($value);
        };

        $this->merge([
            'name' => $clean($this->input('name')) ?: null,
            'email' => ($e = $clean($this->input('email'))) ? strtolower($e) : null,
            'message' => $clean($this->input('message')),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'category' => ['required', 'string', Rule::in(array_keys(config('feedback.categories')))],
            'message' => [
                'required', 'string',
                'min:'.config('feedback.message_min'),
                'max:'.config('feedback.message_max'),
            ],
            // Honeypot: real users never see or fill this field.
            'website' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'message.min' => 'Please write at least '.config('feedback.message_min').' characters.',
            'message.max' => 'Please keep your feedback under '.config('feedback.message_max').' characters.',
            'rating.required' => 'Please choose a rating from 1 to 5 stars.',
            'rating.between' => 'Please choose a rating from 1 to 5 stars.',
            'category.required' => 'Please choose a category.',
            'category.in' => 'Please choose a valid category.',
        ];
    }
}
