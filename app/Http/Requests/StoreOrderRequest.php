<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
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
                'required',
                'string',
                Rule::in(['BTC', 'ETH']),
            ],
            'side' => [
                'required',
                'string',
                Rule::in(['buy', 'sell']),
            ],
            'price' => [
                'required',
                'numeric',
                'min:0.00000001',
                'max:999999999.99999999',
            ],
            'amount' => [
                'required',
                'numeric',
                'min:0.00000001',
                'max:999999999.99999999',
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
            'symbol.required' => 'Symbol is required.',
            'symbol.in' => 'Symbol must be either BTC or ETH.',
            'side.required' => 'Order side is required.',
            'side.in' => 'Order side must be either buy or sell.',
            'price.required' => 'Price is required.',
            'price.numeric' => 'Price must be a valid number.',
            'price.min' => 'Price must be greater than 0.',
            'price.max' => 'Price is too large.',
            'amount.required' => 'Amount is required.',
            'amount.numeric' => 'Amount must be a valid number.',
            'amount.min' => 'Amount must be greater than 0.',
            'amount.max' => 'Amount is too large.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'symbol' => 'symbol',
            'side' => 'order side',
            'price' => 'price',
            'amount' => 'amount',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Trim string inputs
        if ($this->has('symbol')) {
            $this->merge([
                'symbol' => strtoupper(trim($this->symbol)),
            ]);
        }

        if ($this->has('side')) {
            $this->merge([
                'side' => strtolower(trim($this->side)),
            ]);
        }
    }
}
