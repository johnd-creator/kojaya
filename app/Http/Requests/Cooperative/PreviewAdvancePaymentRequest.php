<?php

namespace App\Http\Requests\Cooperative;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PreviewAdvancePaymentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('manage_cooperative_dues') && $this->user()?->can('manage_cooperative_payment');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cooperative_member_id' => ['required', 'integer'],
            'cooperative_contribution_type_id' => ['required', 'integer'],
            'start_period' => ['required', 'date_format:Y-m'],
            'months' => ['required', 'integer', 'between:1,12'],
        ];
    }
}
