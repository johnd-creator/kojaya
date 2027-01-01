<?php

namespace App\Http\Requests\Cooperative;

use App\Services\Cooperative\CooperativePaymentService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SettleOverdueDuesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return CooperativePaymentService::canSettleOverdue($this->user());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'organization_id' => ['required', 'uuid'],
            'member_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'payment_method' => ['required', 'in:CASH,TRANSFER'],
            'reference_no' => ['nullable', 'required_if:payment_method,TRANSFER', 'string', 'max:100'],
            'reason' => ['required', 'string', 'min:5', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Isi alasan penerimaan setelah jatuh tempo.',
            'reason.min' => 'Tulis alasan minimal 5 karakter.',
            'reference_no.required_if' => 'Isi nomor referensi transfer.',
        ];
    }
}
