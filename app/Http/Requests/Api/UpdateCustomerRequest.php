<?php

namespace App\Http\Requests\Api;

/** تعديل عميل عبر API — كل الحقول اختيارية. */
class UpdateCustomerRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'sometimes|required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'city' => 'nullable|string|max:100',
            'vat_number' => 'nullable|string|max:50',
            'price_list_id' => 'nullable|exists:price_lists,id',
            'is_active' => 'nullable|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'اسم العميل مطلوب.',
            'name.string' => 'اسم العميل يجب أن يكون نصًا.',
            'name.max' => 'اسم العميل يجب ألا يتجاوز 255 حرفًا.',
            'phone.string' => 'رقم الجوال يجب أن يكون نصًا.',
            'phone.max' => 'رقم الجوال يجب ألا يتجاوز 50 حرفًا.',
            'email.email' => 'البريد الإلكتروني غير صالح.',
            'email.max' => 'البريد الإلكتروني يجب ألا يتجاوز 255 حرفًا.',
            'city.string' => 'المدينة يجب أن تكون نصًا.',
            'city.max' => 'المدينة يجب ألا تتجاوز 100 حرف.',
            'vat_number.string' => 'الرقم الضريبي يجب أن يكون نصًا.',
            'vat_number.max' => 'الرقم الضريبي يجب ألا يتجاوز 50 حرفًا.',
            'price_list_id.exists' => 'قائمة الأسعار المحددة غير موجودة.',
            'is_active.boolean' => 'حقل التفعيل يجب أن يكون صحيحًا أو خاطئًا.',
        ];
    }

    public function messagesEn(): array
    {
        return [
            'name.Required' => 'The name field is required.',
            'name.String' => 'The name field must be a string.',
            'name.Max' => 'The name field must not exceed 255 characters.',
            'phone.String' => 'The phone field must be a string.',
            'phone.Max' => 'The phone field must not exceed 50 characters.',
            'email.Email' => 'The email field must be a valid email address.',
            'email.Max' => 'The email field must not exceed 255 characters.',
            'city.String' => 'The city field must be a string.',
            'city.Max' => 'The city field must not exceed 100 characters.',
            'vat_number.String' => 'The vat_number field must be a string.',
            'vat_number.Max' => 'The vat_number field must not exceed 50 characters.',
            'price_list_id.Exists' => 'The selected price list does not exist.',
            'is_active.Boolean' => 'The is_active field must be true or false.',
        ];
    }
}
