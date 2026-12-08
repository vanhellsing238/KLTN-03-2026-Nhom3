<?php

namespace App\Http\Requests\Student\Subjects;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH /api/student/subjects/{subject} – { name?, description? } (chỉ đổi trường được gửi).
 */
class UpdateSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(SubjectRules::prepare($this->all()));
    }

    public function rules(): array
    {
        return SubjectRules::fields(partial: true);
    }

    public function messages(): array
    {
        return SubjectRules::messages();
    }
}
