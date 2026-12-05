<?php

namespace App\Http\Requests\Api;

/** تسجيل دفعة على فاتورة عبر API — نفس قواعد نموذج الويب. */
class RecordPaymentRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'amount' => 'required|numeric|min:0.01',
            'method' => 'required|in:cash,bank,transfer,mada',
            'reference' => 'nullable|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'مبلغ الدفعة مطلوب.',
            'amount.numeric' => 'مبلغ الدفعة يجب أن يكون رقمًا.',
            'amount.min' => 'مبلغ الدفعة يجب أن يكون أكبر من صفر.',
            'method.required' => 'طريقة الدفع مطلوبة.',
            'method.in' => 'طريقة الدفع غير صالحة (نقدي / بنك / تحويل / مدى).',
            'reference.string' => 'المرجع يجب أن يكون نصًا.',
            'reference.max' => 'المرجع يجب ألا يتجاوز 255 حرفًا.',
        ];
    }

    public function messagesEn(): array
    {
        return [
            'amount.Required' => 'The amount field is required.',
            'amount.Numeric' => 'The amount field must be a number.',
            'amount.Min' => 'The amount field must be greater than zero.',
            'method.Required' => 'The method field is required.',
            'method.In' => 'The selected method is invalid (cash / bank / transfer / mada).',
            'reference.String' => 'The reference field must be a string.',
            'reference.Max' => 'The reference field must not exceed 255 characters.',
        ];
    }
}
