<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GetMarketStatsRequest extends FormRequest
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
            'hours' => [
                'sometimes',
                'integer',
                'min:1',
                'max:720', // Max 30 days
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
            'hours.integer' => 'Hours must be an integer.',
            'hours.min' => 'Hours must be at least 1.',
            'hours.max' => 'Hours cannot exceed 720 (30 days).',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Set default values
        $this->merge([
            'symbol' => $this->input('symbol', 'BTC'),
            'hours' => $this->input('hours', 24),
        ]);

        // Normalize symbol
        if ($this->has('symbol')) {
            $this->merge([
                'symbol' => strtoupper(trim($this->symbol)),
            ]);
        }
    }
}
