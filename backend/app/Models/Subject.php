<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Môn học cá nhân của sinh viên (MÔN-HỌC-1, migration 2026_12_08_000001). Dùng để nhóm tài liệu cá nhân; chỉ chủ sở
 * hữu đọc/sửa/xóa qua API sinh viên, không có API admin. Không cột nào gán hàng loạt: SubjectService đặt giá trị đã
 * kiểm tra bằng forceFill, user_id luôn lấy từ người gọi.
 */
#[Hidden(['user_id'])]
class Subject extends Model
{
    /** Độ dài tối đa tên môn (cột VARCHAR(100), khớp giới hạn môn học của tài liệu). */
    public const NAME_MAX_LENGTH = 100;

    /** Độ dài tối đa mô tả (cột VARCHAR(500)). */
    public const DESCRIPTION_MAX_LENGTH = 500;

    /** Số môn tối đa mỗi sinh viên – chặn tạo tràn lan. */
    public const MAX_PER_USER = 100;

    /**
     * @var list<string>
     */
    protected $fillable = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Tài liệu cá nhân thuộc môn (không gồm tài liệu đã xóa mềm – SoftDeletes của Document).
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}
