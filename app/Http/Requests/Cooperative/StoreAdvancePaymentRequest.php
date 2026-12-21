<?php

namespace App\Http\Requests\Cooperative;

use Illuminate\Contracts\Validation\ValidationRule;

class StoreAdvancePaymentRequest extends PreviewAdvancePaymentRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return parent::authorize();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'idempotency_key' => ['required', 'uuid'],
            'snapshot' => ['required', 'string', 'size:64'],
            'amount' => ['required', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D'],
            'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payment_method' => ['required', 'in:CASH,TRANSFER'],
            'reference_no' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ];
    }
}
