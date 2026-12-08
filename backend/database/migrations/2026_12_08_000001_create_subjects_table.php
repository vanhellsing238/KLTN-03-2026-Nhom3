<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MÔN-HỌC-1 – bảng `subjects`: môn học cá nhân của sinh viên ("Môn học của tôi"), dùng để nhóm tài liệu cá nhân.
 *
 * - Mỗi môn thuộc đúng một sinh viên (`user_id`); admin không có API môn học (môn của khóa học vẫn là cột chữ
 *   `courses.subject` do admin nhập).
 * - UNIQUE (user_id, name): một sinh viên không có hai môn trùng tên. Trên MySQL, so khớp theo collation của bảng
 *   (không phân biệt hoa/thường) nên "CSDL" và "csdl" là một môn.
 * - Xóa môn là xóa hẳn (không phải dữ liệu lịch sử: không làm căn cứ tiến độ/điểm/chứng chỉ); backend chặn xóa khi
 *   môn còn tài liệu đang dùng. FK user_id RESTRICT theo quy ước không xóa dây chuyền.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'name'], 'uq_subjects_user_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subjects');
    }
};
