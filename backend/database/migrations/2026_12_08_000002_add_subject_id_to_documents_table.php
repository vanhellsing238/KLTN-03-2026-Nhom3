<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MÔN-HỌC-1 – gắn tài liệu cá nhân với môn học: `documents.subject_id` (NULL được) → subjects.id.
 *
 * - Chỉ tài liệu cá nhân (scope = personal) có subject_id; học liệu khóa học giữ NULL (môn theo courses.subject).
 * - Cột chữ `documents.subject` GIỮ NGUYÊN: là bản sao tên môn (AI, lọc, thống kê, lộ trình đang đọc cột này); khi
 *   đổi tên môn, backend cập nhật lại cột chữ của các tài liệu thuộc môn đó.
 * - FK ON DELETE SET NULL: backend chỉ cho xóa môn khi không còn tài liệu CHƯA xóa thuộc môn; tài liệu đã xóa mềm (giữ
 *   cho quiz/bài làm cũ) chỉ mất liên kết nhóm, vẫn giữ tên môn dạng chữ.
 *
 * Dữ liệu cũ: tạo môn cho mỗi (user_id, tên môn) khác nhau của tài liệu cá nhân (kể cả đã xóa mềm) rồi gán subject_id.
 * Tên được trim, cắt còn 100 ký tự; các biến thể mà database coi là trùng (MySQL: khác hoa/thường hoặc dấu) gộp về một
 * môn, lấy tên của lần xuất hiện đầu tiên.
 * Không sửa cột chữ documents.subject.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->foreignId('subject_id')->nullable()
                ->constrained('subjects')->nullOnDelete();
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('subject_id');
        });
    }

    private function backfill(): void
    {
        $now = now();
        /** @var array<string, int|null> $subjectIds khóa "user_id|tên" → subjects.id */
        $subjectIds = [];

        DB::table('documents')
            ->where('scope', 'personal')
            ->whereNotNull('subject')
            ->select(['id', 'user_id', 'subject'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) use (&$subjectIds, $now): void {
                foreach ($rows as $row) {
                    $name = mb_substr(trim((string) $row->subject), 0, 100);
                    if ($name === '') {
                        continue;
                    }
                    $key = $row->user_id.'|'.$name;
                    // So khớp bằng chính collation của database (MySQL: không phân biệt hoa/thường, dấu) để không
                    // vi phạm UNIQUE (user_id, name) khi hai biến thể được database coi là trùng
                    $subjectIds[$key] ??= DB::table('subjects')->where('user_id', $row->user_id)
                        ->where('name', $name)->value('id');
                    if ($subjectIds[$key] === null) {
                        $subjectIds[$key] = DB::table('subjects')->insertGetId([
                            'user_id' => $row->user_id,
                            'name' => $name,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                    DB::table('documents')->where('id', $row->id)->update(['subject_id' => $subjectIds[$key]]);
                }
            });
    }
};
