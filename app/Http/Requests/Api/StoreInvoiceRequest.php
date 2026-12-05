<?php

namespace App\Http\Requests\Api;

/**
 * إنشاء فاتورة عبر API — نفس قواعد نموذج الويب
 * (`SalesController::invoicesStore`): السطور تُحلّ أسعارها وخصوماتها
 * عبر `PricingService` قبل حساب الإجماليات، فالويب والـ API لا يفترقان.
 */
class StoreInvoiceRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'customer_id' => 'required|exists:customers,id',
            'quotation_id' => 'nullable|exists:quotations,id',
            'date' => 'required|date',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'lines' => 'required|array|min:1',
            'lines.*.description' => 'required|string|max:255',
            'lines.*.product_id' => 'nullable|exists:products,id',
            'lines.*.quantity' => 'required|integer|min:1',
            'lines.*.unit_price' => 'nullable|numeric|min:0',
            'lines.*.discount_percent' => 'nullable|numeric|min:0|max:100',
            'lines.*.vat_rate' => 'nullable|numeric|min:0|max:100',
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'العميل مطلوب.',
            'customer_id.exists' => 'العميل المحدد غير موجود.',
            'quotation_id.exists' => 'عرض السعر المحدد غير موجود.',
            'date.required' => 'تاريخ الفاتورة مطلوب.',
            'date.date' => 'تاريخ الفاتورة غير صالح.',
            'due_date.date' => 'تاريخ الاستحقاق غير صالح.',
            'notes.string' => 'الملاحظات يجب أن تكون نصًا.',
            'lines.required' => 'سطور الفاتورة مطلوبة.',
            'lines.array' => 'سطور الفاتورة يجب أن تكون قائمة.',
            'lines.min' => 'أضف بندًا واحدًا على الأقل.',
            'lines.*.description.required' => 'وصف كل سطر مطلوب.',
            'lines.*.description.string' => 'وصف السطر يجب أن يكون نصًا.',
            'lines.*.description.max' => 'وصف السطر يجب ألا يتجاوز 255 حرفًا.',
            'lines.*.product_id.exists' => 'أحد المنتجات المحددة غير موجود.',
            'lines.*.quantity.required' => 'كمية كل سطر مطلوبة.',
            'lines.*.quantity.integer' => 'كمية السطر يجب أن تكون عددًا صحيحًا.',
            'lines.*.quantity.min' => 'كمية السطر يجب أن تكون 1 على الأقل.',
            'lines.*.unit_price.numeric' => 'سعر الوحدة يجب أن يكون رقمًا.',
            'lines.*.unit_price.min' => 'سعر الوحدة لا يمكن أن يكون سالبًا.',
            'lines.*.discount_percent.numeric' => 'نسبة الخصم يجب أن تكون رقمًا.',
            'lines.*.discount_percent.min' => 'نسبة الخصم لا يمكن أن تكون سالبة.',
            'lines.*.discount_percent.max' => 'نسبة الخصم لا يمكن أن تتجاوز 100.',
            'lines.*.vat_rate.numeric' => 'نسبة الضريبة يجب أن تكون رقمًا.',
            'lines.*.vat_rate.min' => 'نسبة الضريبة لا يمكن أن تكون سالبة.',
            'lines.*.vat_rate.max' => 'نسبة الضريبة لا يمكن أن تتجاوز 100.',
        ];
    }

    public function messagesEn(): array
    {
        return [
            'customer_id.Required' => 'The customer_id field is required.',
            'customer_id.Exists' => 'The selected customer does not exist.',
            'quotation_id.Exists' => 'The selected quotation does not exist.',
            'date.Required' => 'The date field is required.',
            'date.Date' => 'The date field must be a valid date.',
            'due_date.Date' => 'The due_date field must be a valid date.',
            'notes.String' => 'The notes field must be a string.',
            'lines.Required' => 'The lines field is required.',
            'lines.Array' => 'The lines field must be an array.',
            'lines.Min' => 'Add at least one line.',
            'lines.*.description.Required' => 'The description of each line is required.',
            'lines.*.description.String' => 'The line description must be a string.',
            'lines.*.description.Max' => 'The line description must not exceed 255 characters.',
            'lines.*.product_id.Exists' => 'One of the selected products does not exist.',
            'lines.*.quantity.Required' => 'The quantity of each line is required.',
            'lines.*.quantity.Integer' => 'The line quantity must be an integer.',
            'lines.*.quantity.Min' => 'The line quantity must be at least 1.',
            'lines.*.unit_price.Numeric' => 'The unit price must be a number.',
            'lines.*.unit_price.Min' => 'The unit price cannot be negative.',
            'lines.*.discount_percent.Numeric' => 'The discount percent must be a number.',
            'lines.*.discount_percent.Min' => 'The discount percent cannot be negative.',
            'lines.*.discount_percent.Max' => 'The discount percent cannot exceed 100.',
            'lines.*.vat_rate.Numeric' => 'The vat rate must be a number.',
            'lines.*.vat_rate.Min' => 'The vat rate cannot be negative.',
            'lines.*.vat_rate.Max' => 'The vat rate cannot exceed 100.',
        ];
    }
}
