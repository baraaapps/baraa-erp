<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * قاعدة طلبات API (v1.9).
 *
 * الصلاحيات تُفرض عبر وسيط المسار `permission:...`، لذا `authorize()`
 * تكتفي بـ true. عند فشل التحقق يُرجع غلاف الخطأ الموحد (422) مع
 * رسائل الحقول بالعربية (`errors`) وبالإنجليزية (`errors_en`).
 * لا يوجد ملف `lang/ar/validation.php` في المشروع، لذا تُكتب رسائل
 * كل طلب صراحةً في `messages()` (عربي) و`messagesEn()` (إنجليزي).
 */
abstract class ApiFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** رسائل الحقول بالإنجليزية، مفاتيحها `field.Rule` (مثل `name.Required`). */
    public function messagesEn(): array
    {
        return [];
    }

    protected function failedValidation(Validator $validator): void
    {
        $errorsEn = [];

        foreach ($validator->failed() as $field => $rules) {
            foreach ($rules as $rule => $params) {
                $key = $field.'.'.$rule;
                $errorsEn[$field][] = $this->messagesEn()[$key]
                    ?? $this->messagesEn()[$field]
                    ?? 'The '.$field.' field is invalid.';
            }
        }

        throw new HttpResponseException(response()->json([
            'success' => false,
            'error' => [
                'code' => 'validation_error',
                'message' => 'بيانات غير صالحة — تحقق من الحقول وأعد المحاولة.',
                'message_en' => 'Validation failed.',
                'errors' => $validator->errors()->toArray(),
                'errors_en' => $errorsEn,
            ],
        ], 422));
    }
}
