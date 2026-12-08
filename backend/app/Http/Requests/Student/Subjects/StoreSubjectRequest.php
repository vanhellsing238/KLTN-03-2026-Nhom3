<?php

namespace App\Http\Requests\Student\Subjects;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/student/subjects – { name, description? }.
 */
class StoreSubjectRequest extends FormRequest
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
        return SubjectRules::fields(partial: false);
    }

    public function messages(): array
    {
        return SubjectRules::messages();
    }
}
