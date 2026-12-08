<?php

namespace App\Http\Resources\Student\Subjects;

use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Môn học cá nhân (liệt kê tường minh; không trả user_id). documents_count = số tài liệu cá nhân chưa xóa thuộc môn.
 *
 * @mixin Subject
 */
class SubjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'documents_count' => (int) ($this->documents_count ?? 0),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
