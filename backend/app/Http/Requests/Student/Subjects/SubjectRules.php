<?php

namespace App\Http\Requests\Student\Subjects;

use App\Models\Subject;

/**
 * Quy tắc kiểm tra dùng chung cho tạo/sửa môn học (MÔN-HỌC-1). Trùng tên và giới hạn số môn do SubjectService kiểm tra.
 */
final class SubjectRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function fields(bool $partial): array
    {
        $presence = $partial ? 'filled' : 'required';

        return [
            'name' => [$presence, 'string', 'min:1', 'max:'.Subject::NAME_MAX_LENGTH],
            'description' => ['sometimes', 'nullable', 'string', 'max:'.Subject::DESCRIPTION_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên môn học.',
            'name.filled' => 'Vui lòng nhập tên môn học.',
            'name.string' => 'Tên môn học không hợp lệ.',
            'name.min' => 'Vui lòng nhập tên môn học.',
            'name.max' => 'Tên môn học không được vượt quá '.Subject::NAME_MAX_LENGTH.' ký tự.',
            'description.string' => 'Mô tả không hợp lệ.',
            'description.max' => 'Mô tả không được vượt quá '.Subject::DESCRIPTION_MAX_LENGTH.' ký tự.',
        ];
    }

    /**
     * Trim trước khi kiểm tra để tên chỉ gồm khoảng trắng bị coi là trống.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function prepare(array $input): array
    {
        $merged = [];
        foreach (['name', 'description'] as $field) {
            if (array_key_exists($field, $input) && is_string($input[$field])) {
                $merged[$field] = trim($input[$field]);
            }
        }

        return $merged;
    }
}
