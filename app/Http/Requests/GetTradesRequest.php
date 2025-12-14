<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GetTradesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorization handled by middleware
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'symbol' => [
                'sometimes',
                'string',
                Rule::in(['BTC', 'ETH']),
            ],
            'from' => [
                'sometimes',
                'date',
                'before_or_equal:now',
            ],
            'to' => [
                'sometimes',
                'date',
                'after_or_equal:from',
                'before_or_equal:now',
            ],
            'limit' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],
            'page' => [
                'sometimes',
                'integer',
                'min:1',
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'symbol.in' => 'Symbol must be either BTC or ETH.',
            'from.date' => 'From date must be a valid date.',
            'from.before_or_equal' => 'From date cannot be in the future.',
            'to.date' => 'To date must be a valid date.',
            'to.after_or_equal' => 'To date must be after or equal to from date.',
            'to.before_or_equal' => 'To date cannot be in the future.',
            'limit.min' => 'Limit must be at least 1.',
            'limit.max' => 'Limit cannot exceed 100.',
            'page.min' => 'Page must be at least 1.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Cap limit at 100 before validation
        $limit = $this->input('limit', 50);
        if ($limit > 100) {
            $limit = 100;
        }

        // Set default values
        $this->merge([
            'limit' => $limit,
            'page' => $this->input('page', 1),
        ]);

        // Normalize symbol
        if ($this->has('symbol')) {
            $this->merge([
                'symbol' => strtoupper(trim($this->symbol)),
            ]);
        }
    }
}
