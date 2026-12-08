<?php

namespace App\Http\Requests\Admin\Courses;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/admin/courses/{course}/cover – multipart { image }.
 *
 * Chỉ nhận ảnh JPG, PNG, WebP (kiểm tra theo nội dung tệp, không nhận SVG/GIF), tối đa 2 MB, kích thước 200×100 đến
 * 4000×4000 px. Tên tệp gốc không được dùng để lưu.
 */
class UpdateCourseCoverRequest extends FormRequest
{
    public const MAX_SIZE_KB = 2048;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => [
                'bail',
                'required',
                'file',
                'max:'.self::MAX_SIZE_KB,
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'dimensions:min_width=200,min_height=100,max_width=4000,max_height=4000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'image.required' => 'Vui lòng chọn ảnh bìa.',
            'image.file' => 'Ảnh tải lên không hợp lệ.',
            'image.uploaded' => 'Không tải được ảnh lên máy chủ. Ảnh có thể vượt quá 2 MB.',
            'image.max' => 'Ảnh bìa không được vượt quá 2 MB.',
            'image.mimes' => 'Chỉ chấp nhận ảnh JPG, PNG hoặc WebP.',
            'image.mimetypes' => 'Chỉ chấp nhận ảnh JPG, PNG hoặc WebP.',
            'image.dimensions' => 'Ảnh bìa phải rộng ít nhất 200 px, cao ít nhất 100 px và không quá 4000 × 4000 px.',
        ];
    }
}
